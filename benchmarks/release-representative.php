<?php

declare(strict_types=1);

namespace Infocyph\ArrayKit\Benchmarks;

use RuntimeException;
use Symfony\Component\Process\Process;

require dirname(__DIR__) . '/vendor/autoload.php';

const RELEASE_BASELINE_TAG = '5.4.0';
const RELEASE_REPETITIONS = 3;
const RELEASE_STABILITY_SPREAD_PERCENT = 10.0;

/** @var list<array{name:string,operations:int,warmup:int}> $workloadSpecs */
$workloadSpecs = [
    ['name' => 'array-query', 'operations' => 100, 'warmup' => 20],
    ['name' => 'dot-config', 'operations' => 100, 'warmup' => 20],
    ['name' => 'config-snapshot', 'operations' => 100, 'warmup' => 20],
    ['name' => 'lazy-array', 'operations' => 100, 'warmup' => 20],
    ['name' => 'lazy-bound', 'operations' => 100, 'warmup' => 20],
    ['name' => 'shape', 'operations' => 100, 'warmup' => 20],
    ['name' => 'dotenv', 'operations' => 100, 'warmup' => 20],
    ['name' => 'lazy-file-cold', 'operations' => 40, 'warmup' => 10],
    ['name' => 'lazy-file-generated', 'operations' => 60, 'warmup' => 10],
];

$root = dirname(__DIR__);
$worker = __DIR__ . '/release-workload.php';
$buildDirectory = $root . '/build';
$pid = getmypid();
if ($pid === false) {
    throw new RuntimeException('Unable to determine benchmark process ID.');
}
$baselineDirectory = sys_get_temp_dir() . '/arraykit-release-baseline-' . $pid;
$candidateDirectory = sys_get_temp_dir() . '/arraykit-release-candidate-' . $pid;

if (!is_dir($buildDirectory) && !mkdir($buildDirectory, 0777, true)) {
    throw new RuntimeException('Unable to create release benchmark build directory.');
}

try {
    releasePrepareBaseline($root, $baselineDirectory);
    $candidateSha = trim(releaseProcess(['git', 'rev-parse', 'HEAD'], $root));
    releasePrepareCheckout($root, $candidateDirectory, $candidateSha);
    $environment = releaseEnvironment();
    $baselineSha = trim(releaseProcess(['git', 'rev-parse', RELEASE_BASELINE_TAG . '^{commit}'], $root));
    $releases = [
        'baseline' => RELEASE_BASELINE_TAG . '@' . $baselineSha,
        'control' => RELEASE_BASELINE_TAG . '@' . $baselineSha,
        'candidate' => 'candidate@' . $candidateSha,
    ];
    $workloads = releaseBenchmarkWorkloads(
        ['baseline' => $baselineDirectory, 'control' => $baselineDirectory, 'candidate' => $candidateDirectory],
        $worker,
        $workloadSpecs,
    );
    foreach ($releases as $name => $release) {
        releaseWriteJson($buildDirectory . '/release-' . $name . '.json', [
            'schema_version' => 1,
            'generated_at' => gmdate(DATE_ATOM),
            'environment' => [...$environment, 'release' => $release],
            'workloads' => $workloads[$name],
        ]);
    }

    fwrite(STDOUT, sprintf(
        "Interleaved representative benchmark generated for %s and %s.\n",
        $releases['baseline'],
        $releases['candidate'],
    ));
} finally {
    releaseRemoveBaseline($root, $baselineDirectory);
    releaseRemoveBaseline($root, $candidateDirectory);
}

/**
 * @param array<string, string> $locations
 * @param list<array{name:string,operations:int,warmup:int}> $specs
 * @return array<string, list<array<string, mixed>>>
 * @throws \RuntimeException
 * @throws \Symfony\Component\Process\Exception\LogicException
 * @throws \Symfony\Component\Process\Exception\InvalidArgumentException
 */
function releaseBenchmarkWorkloads(array $locations, string $worker, array $specs): array
{
    $workloads = [];
    foreach ($specs as $spec) {
        foreach ([1, 2, 4] as $concurrency) {
            foreach (releaseInterleavedWorkload($locations, $worker, $spec, $concurrency) as $name => $workload) {
                $workloads[$name][] = $workload;
            }
        }
    }

    return $workloads;
}

/**
 * @param array<string, string> $locations
 * @param array{name:string,operations:int,warmup:int} $spec
 * @return array<string, array<string, mixed>>
 * @throws \RuntimeException
 * @throws \Symfony\Component\Process\Exception\LogicException
 * @throws \Symfony\Component\Process\Exception\InvalidArgumentException
 */
function releaseInterleavedWorkload(array $locations, string $worker, array $spec, int $concurrency): array
{
    $trials = [];
    $order = array_keys($locations);
    for ($trial = 0; $trial < RELEASE_REPETITIONS; $trial++) {
        foreach ($order as $name) {
            $trials[$name][] = releaseBenchmarkTrial(
                $locations[$name],
                $worker,
                $spec['name'],
                $spec['operations'],
                $spec['warmup'],
                $concurrency,
            );
        }
        $order = [...array_slice($order, 1), ...array_slice($order, 0, 1)];
    }

    return array_map(static fn(array $samples): array => releaseBenchmarkWorkload($samples, $spec, $concurrency), $trials);
}

/**
 * @param non-empty-list<array{
 *     attempted:int, successful:int, failed:int, successful_rpm:float, elapsed_seconds:float,
 *     latencies_ms:list<float>, cpu_average_percent:float, cpu_peak_percent:float, cpu_seconds:float,
 *     memory_average_mb:float, memory_peak_mb:float, memory_growth_mb:float,
 *     rss_peak_mb:float, files_loaded:int, classes_loaded:int
 * }> $trials
 * @param array{name:string,operations:int,warmup:int} $spec
 * @return array<string, mixed>
 */
function releaseBenchmarkWorkload(array $trials, array $spec, int $concurrency): array
{
    $rpms = array_column($trials, 'successful_rpm');
    $latencies = [];
    $attempted = 0;
    $successful = 0;
    $failed = 0;
    $cpuAverages = [];
    $cpuPeaks = [];
    $memoryAverages = [];
    $memoryPeaks = [];
    $memoryGrowth = [];

    foreach ($trials as $trial) {
        $attempted += $trial['attempted'];
        $successful += $trial['successful'];
        $failed += $trial['failed'];
        $latencies = [...$latencies, ...$trial['latencies_ms']];
        $cpuAverages[] = $trial['cpu_average_percent'];
        $cpuPeaks[] = $trial['cpu_peak_percent'];
        $memoryAverages[] = $trial['memory_average_mb'];
        $memoryPeaks[] = $trial['memory_peak_mb'];
        $memoryGrowth[] = $trial['memory_growth_mb'];
    }

    $medianRpm = releasePercentile($rpms, 50);
    $spread = $medianRpm > 0
        ? ((max($rpms) - min($rpms)) / $medianRpm) * 100.0
        : 100.0;

    return [
        'name' => $spec['name'] . '-c' . $concurrency,
        'type' => 'component',
        'metadata' => [
            'suite' => 'arraykit-5.3-release',
            'dataset' => 'deterministic-v1',
            'operations_per_worker' => $spec['operations'],
            'valid_output_only' => true,
            'rpm_samples' => $rpms,
            'composer_mode' => 'no-dev-authoritative with optional Runwire 5.0',
            'rss_peak_mb' => max(array_column($trials, 'rss_peak_mb')),
            'php_files_loaded' => max(array_column($trials, 'files_loaded')),
            'php_classes_loaded' => max(array_column($trials, 'classes_loaded')),
            'cpu_seconds_per_success' => $successful > 0 ? array_sum(array_column($trials, 'cpu_seconds')) / (float) $successful : null,
        ],
        'repetitions' => RELEASE_REPETITIONS,
        'warmup_operations' => $spec['warmup'],
        'duration_seconds' => array_sum(array_column($trials, 'elapsed_seconds')) / (float) count($trials),
        'concurrency' => $concurrency,
        'result' => [
            'attempted_operations' => $attempted,
            'successful_operations' => $successful,
            'failed_operations' => $failed,
            'timeouts' => 0,
            'successful_rpm' => $medianRpm,
            'error_rate' => $attempted > 0 ? $failed / $attempted : 0.0,
            'latency_ms' => [
                'minimum' => $latencies === [] ? null : min($latencies),
                'average' => $latencies === [] ? null : array_sum($latencies) / (float) count($latencies),
                'p50' => releasePercentile($latencies, 50),
                'p95' => releasePercentile($latencies, 95),
                'p99' => releasePercentile($latencies, 99),
                'maximum' => $latencies === [] ? null : max($latencies),
            ],
            'cpu' => [
                'average_percent' => releaseAverage($cpuAverages),
                'peak_percent' => max($cpuPeaks),
            ],
            'memory' => [
                'average_mb' => releaseAverage($memoryAverages),
                'peak_mb' => max($memoryPeaks),
                'growth_mb' => max($memoryGrowth),
            ],
            'stability' => [
                'status' => $failed === 0 && $spread <= RELEASE_STABILITY_SPREAD_PERCENT
                    ? 'stable'
                    : 'unstable',
                'spread_percent' => max(0.0, $spread),
            ],
        ],
    ];
}

/**
 * @return array{
 *     attempted:int,
 *     successful:int,
 *     failed:int,
 *     successful_rpm:float,
 *     elapsed_seconds:float,
 *     latencies_ms:list<float>,
 *     cpu_average_percent:float,
 *     cpu_peak_percent:float,
 *     cpu_seconds:float,
 *     memory_average_mb:float,
 *     memory_peak_mb:float,
 *     memory_growth_mb:float,
 *     rss_peak_mb:float,
 *     files_loaded:int,
 *     classes_loaded:int
 * }
 * @throws RuntimeException
 * @throws \Symfony\Component\Process\Exception\LogicException
 * @throws \Symfony\Component\Process\Exception\InvalidArgumentException
 */
function releaseBenchmarkTrial(
    string $root,
    string $worker,
    string $workload,
    int $operations,
    int $warmup,
    int $concurrency,
): array {
    $processes = [];
    $startedAt = hrtime(true);

    for ($workerIndex = 0; $workerIndex < $concurrency; $workerIndex++) {
        $process = new Process([
            PHP_BINARY,
            '-d',
            'opcache.enable_cli=1',
            '-d',
            'opcache.jit=0',
            '-d',
            'auto_prepend_file=' . $root . '/vendor/autoload.php',
            $worker,
            $workload,
            (string) $operations,
            (string) $warmup,
        ]);
        $process->setTimeout(120);
        $process->start();
        $processes[] = $process;
    }

    $results = [];

    foreach ($processes as $process) {
        $exitCode = $process->wait();
        if ($exitCode !== 0) {
            throw new RuntimeException(
                'Release benchmark worker failed: ' . trim($process->getErrorOutput()),
            );
        }

        $decoded = json_decode(trim($process->getOutput()), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($decoded)) {
            throw new RuntimeException('Release benchmark worker returned invalid JSON.');
        }

        $results[] = releaseValidateWorkerResult($decoded);
    }

    if ($results === []) {
        throw new RuntimeException('Benchmark trial returned no worker results.');
    }

    $elapsedSeconds = max((hrtime(true) - $startedAt) / 1_000_000_000, 0.000001);
    $attempted = 0;
    $successful = 0;
    $failed = 0;
    $latencies = [];
    $cpuSeconds = 0.0;
    $cpuPeaks = [];
    $memoryInitial = [];
    $memoryFinal = [];
    $memoryPeak = [];

    foreach ($results as $result) {
        $attempted += $result['attempted'];
        $successful += $result['successful'];
        $failed += $result['failed'];
        $latencies = [...$latencies, ...$result['latencies_ms']];
        $cpuSeconds += $result['cpu_seconds'];
        $cpuPeaks[] = $result['cpu_percent'];
        $memoryInitial[] = $result['memory_initial_mb'];
        $memoryFinal[] = $result['memory_final_mb'];
        $memoryPeak[] = $result['memory_peak_mb'];
    }

    $averageInitial = releaseAverage($memoryInitial) ?? 0.0;
    $averageFinal = releaseAverage($memoryFinal) ?? 0.0;

    return [
        'attempted' => $attempted,
        'successful' => $successful,
        'failed' => $failed,
        'successful_rpm' => ((float) $successful / (float) $elapsedSeconds) * 60.0,
        'elapsed_seconds' => $elapsedSeconds,
        'latencies_ms' => $latencies,
        'cpu_average_percent' => ($cpuSeconds / (float) $elapsedSeconds) * 100.0,
        'cpu_peak_percent' => max($cpuPeaks),
        'cpu_seconds' => $cpuSeconds,
        'memory_average_mb' => $averageFinal,
        'memory_peak_mb' => max($memoryPeak),
        'memory_growth_mb' => max(0.0, $averageFinal - $averageInitial),
        'rss_peak_mb' => max(array_column($results, 'rss_peak_mb')),
        'files_loaded' => max(array_column($results, 'files_loaded')),
        'classes_loaded' => max(array_column($results, 'classes_loaded')),
    ];
}

/**
 * @param array<array-key,mixed> $result
 * @return array{attempted:int,successful:int,failed:int,latencies_ms:list<float>,cpu_seconds:float,cpu_percent:float,memory_initial_mb:float,memory_final_mb:float,memory_peak_mb:float,rss_peak_mb:float,files_loaded:int,classes_loaded:int}
 * @throws RuntimeException
 */
function releaseValidateWorkerResult(array $result): array
{
    $attempted = $result['attempted'] ?? null;
    $successful = $result['successful'] ?? null;
    $failed = $result['failed'] ?? null;
    $rawLatencies = $result['latencies_ms'] ?? null;
    if (!is_int($attempted) || !is_int($successful) || !is_int($failed)
        || $attempted < 0 || $successful < 0 || $failed < 0
        || $attempted !== $successful + $failed
        || !is_array($rawLatencies) || !array_is_list($rawLatencies)
        || count($rawLatencies) !== $attempted
    ) {
        throw new RuntimeException('Release benchmark worker returned invalid operation counts or latency samples.');
    }
    $latencies = array_map(releaseMetric(...), $rawLatencies);

    return [
        'attempted' => $attempted,
        'successful' => $successful,
        'failed' => $failed,
        'latencies_ms' => $latencies,
        'cpu_seconds' => releaseMetric($result['cpu_seconds'] ?? null),
        'cpu_percent' => releaseMetric($result['cpu_percent'] ?? null),
        'memory_initial_mb' => releaseMetric($result['memory_initial_mb'] ?? null),
        'memory_final_mb' => releaseMetric($result['memory_final_mb'] ?? null),
        'memory_peak_mb' => releaseMetric($result['memory_peak_mb'] ?? null),
        'rss_peak_mb' => releaseMetric($result['rss_peak_mb'] ?? null),
        'files_loaded' => (int) releaseMetric($result['files_loaded'] ?? null),
        'classes_loaded' => (int) releaseMetric($result['classes_loaded'] ?? null),
    ];
}

/** @throws RuntimeException */
function releaseMetric(mixed $value): float
{
    if ((!is_int($value) && !is_float($value)) || !is_finite((float) $value) || $value < 0) {
        throw new RuntimeException('Release benchmark worker returned an invalid numeric metric.');
    }

    return (float) $value;
}

/**
 * @return array<string, mixed>
 */
function releaseEnvironment(): array
{
    $extensions = get_loaded_extensions();
    sort($extensions);

    $cpuModel = 'unknown';
    $cpuInfo = is_readable('/proc/cpuinfo') ? file_get_contents('/proc/cpuinfo') : false;
    if (is_string($cpuInfo) && preg_match('/^model name\s*:\s*(.+)$/m', $cpuInfo, $matches) === 1) {
        $cpuModel = trim($matches[1]);
    }

    $operatingSystem = php_uname('s') . ' ' . php_uname('r');
    $runner = getenv('RUNNER_NAME');
    $runner = is_string($runner) && $runner !== '' ? $runner : php_uname('n');
    $fingerprintPayload = implode('|', [
        PHP_VERSION,
        PHP_SAPI,
        $operatingSystem,
        $cpuModel,
        $runner,
        implode(',', $extensions),
    ]);

    return [
        'stable' => getenv('ARRAYKIT_BENCHMARK_STABLE') === '1',
        'fingerprint' => hash('sha256', $fingerprintPayload),
        'php_version' => PHP_VERSION,
        'php_sapi' => PHP_SAPI,
        'operating_system' => $operatingSystem,
        'cpu_model' => $cpuModel,
        'memory_limit' => ini_get('memory_limit'),
        'opcache' => 'cli-enabled',
        'jit' => false,
        'xdebug' => extension_loaded('xdebug'),
        'extensions' => $extensions,
        'runner' => $runner,
    ];
}

/** @param list<float> $values */
function releaseAverage(array $values): ?float
{
    return $values === [] ? null : array_sum($values) / (float) count($values);
}

/** @param list<float> $values */
function releasePercentile(array $values, int $percentile): ?float
{
    if ($values === []) {
        return null;
    }

    sort($values, SORT_NUMERIC);
    $index = (int) ceil(((float) $percentile / 100.0) * (float) count($values)) - 1;
    $index = max(0, min(count($values) - 1, $index));

    return $values[$index];
}

/**
 * @throws \Symfony\Component\Process\Exception\LogicException
 * @throws \Symfony\Component\Process\Exception\ProcessStartFailedException
 * @throws \Symfony\Component\Process\Exception\RuntimeException
 * @throws \Symfony\Component\Process\Exception\ProcessTimedOutException
 * @throws \Symfony\Component\Process\Exception\ProcessSignaledException
 * @throws \Symfony\Component\Process\Exception\InvalidArgumentException
 * @throws RuntimeException
 */
function releasePrepareBaseline(string $root, string $baselineDirectory): void
{
    releaseRemoveBaseline($root, $baselineDirectory);

    $verify = new Process(['git', 'rev-parse', '--verify', RELEASE_BASELINE_TAG . '^{commit}'], $root);
    $verify->run();

    if (!$verify->isSuccessful()) {
        releaseProcess([
            'git',
            'fetch',
            '--depth=1',
            'origin',
            'refs/tags/' . RELEASE_BASELINE_TAG . ':refs/tags/' . RELEASE_BASELINE_TAG,
        ], $root);
    }

    releasePrepareCheckout($root, $baselineDirectory, RELEASE_BASELINE_TAG);
}

/**
 * @throws \RuntimeException
 * @throws \Symfony\Component\Process\Exception\LogicException
 * @throws \Symfony\Component\Process\Exception\InvalidArgumentException
 */
function releasePrepareCheckout(string $root, string $checkout, string $revision): void
{
    releaseProcess(['git', 'worktree', 'add', '--detach', $checkout, $revision], $root);
    releaseProcess(['composer', 'remove', '--dev', '--no-update', '--no-plugins', 'infocyph/runwire'], $checkout);
    releaseProcess(['composer', 'require', '--no-update', '--no-plugins', 'infocyph/runwire:5.0'], $checkout);
    releaseProcess([
        'composer',
        'install',
        '--no-dev',
        '--no-interaction',
        '--prefer-dist',
        '--no-progress',
        '--classmap-authoritative',
    ], $checkout, 240);
}

/**
 * @param list<string> $command
 * @throws \Symfony\Component\Process\Exception\LogicException
 * @throws \Symfony\Component\Process\Exception\InvalidArgumentException
 * @throws \Symfony\Component\Process\Exception\ProcessStartFailedException
 * @throws \Symfony\Component\Process\Exception\RuntimeException
 * @throws \Symfony\Component\Process\Exception\ProcessTimedOutException
 * @throws \Symfony\Component\Process\Exception\ProcessSignaledException
 * @throws \RuntimeException
 */
function releaseProcess(array $command, string $workingDirectory, int $timeout = 120): string
{
    $process = new Process($command, $workingDirectory, ['XDEBUG_MODE' => 'off']);
    $process->setTimeout($timeout);
    $process->run();

    if (!$process->isSuccessful()) {
        throw new RuntimeException(sprintf(
            "Command failed: %s\n%s",
            implode(' ', $command),
            trim($process->getErrorOutput()),
        ));
    }

    return $process->getOutput();
}

/**
 * @throws \Symfony\Component\Process\Exception\LogicException
 * @throws \Symfony\Component\Process\Exception\InvalidArgumentException
 * @throws \Symfony\Component\Process\Exception\ProcessStartFailedException
 * @throws \Symfony\Component\Process\Exception\RuntimeException
 * @throws \Symfony\Component\Process\Exception\ProcessTimedOutException
 * @throws \Symfony\Component\Process\Exception\ProcessSignaledException
 */
function releaseRemoveBaseline(string $root, string $baselineDirectory): void
{
    if (!is_dir($baselineDirectory)) {
        return;
    }

    $remove = new Process(
        ['git', 'worktree', 'remove', '--force', $baselineDirectory],
        $root,
    );
    $remove->setTimeout(60);
    $remove->run();

    clearstatcache(true, $baselineDirectory);
    releaseRemoveDirectory($baselineDirectory);
}

function releaseRemoveDirectory(string $directory): void
{
    if (!is_dir($directory)) {
        return;
    }

    $entries = scandir($directory);

    foreach ($entries === false ? [] : $entries as $entry) {
        if ($entry === '.' || $entry === '..') {
            continue;
        }

        $path = $directory . DIRECTORY_SEPARATOR . $entry;
        if (is_dir($path)) {
            releaseRemoveDirectory($path);
        } elseif (is_file($path) || is_link($path)) {
            unlink($path);
        }
    }

    rmdir($directory);
}

/**
 * @param array<string, mixed> $document
 * @throws \RuntimeException
 */
function releaseWriteJson(string $path, array $document): void
{
    $encoded = json_encode($document, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

    if (file_put_contents($path, $encoded . PHP_EOL) === false) {
        throw new RuntimeException('Unable to write release benchmark result: ' . $path);
    }
}
