<?php

declare(strict_types=1);

namespace Infocyph\ArrayKit\Benchmarks;

use Infocyph\ArrayKit\Array\ArrayMulti;
use Infocyph\ArrayKit\Array\ArrayShape;
use Infocyph\ArrayKit\Array\ArraySingle;
use Infocyph\ArrayKit\Array\DotNotation;
use Infocyph\ArrayKit\Collection\LazyCollection;
use Infocyph\ArrayKit\Config\Config;
use Infocyph\ArrayKit\Config\EnvParser;
use Infocyph\ArrayKit\Config\LazyFileConfig;
use Infocyph\Runwire\RequestContext;
use Infocyph\Runwire\RuntimeContext;
use RuntimeException;

$workload = $argv[1] ?? null;
$operations = $argv[2] ?? null;
$warmup = $argv[3] ?? null;

if (!is_string($workload) || !is_numeric($operations) || !is_numeric($warmup)) {
    throw new RuntimeException(
        'Usage: php -d auto_prepend_file=<autoload> release-workload.php <workload> <operations> <warmup>',
    );
}

if (!class_exists(ArrayMulti::class)) {
    throw new RuntimeException('Benchmark runner must bootstrap ArrayKit before launching this worker.');
}

$operations = max(1, (int) $operations);
$warmup = max(0, (int) $warmup);
$temporaryDirectories = [];

$operation = match ($workload) {
    'array-query' => releaseArrayQueryWorkload(),
    'dot-config' => releaseDotConfigWorkload(),
    'config-snapshot' => releaseConfigSnapshotWorkload(),
    'lazy-array' => releaseLazyArrayWorkload(),
    'lazy-bound' => releaseLazyArrayWorkload(bound: true),
    'shape' => static function (): void {
        if (ArrayShape::require(['id' => 1, 'labels' => ['active']], ['id' => 'int', 'labels' => 'list<string>'])['id'] !== 1) {
            throw new RuntimeException('Shape workload returned incorrect output.');
        }
    },
    'dotenv' => static function (): void {
        if (EnvParser::parse("PREFIX=api\nSERVICE=\${PREFIX}-prod\n") !== ['PREFIX' => 'api', 'SERVICE' => 'api-prod']) {
            throw new RuntimeException('Dotenv workload returned incorrect output.');
        }
    },
    'lazy-file-cold' => releaseLazyFileColdWorkload($temporaryDirectories),
    'lazy-file-generated' => releaseLazyFileGeneratedWorkload($temporaryDirectories),
    default => throw new RuntimeException('Unknown release benchmark workload: ' . $workload),
};

for ($index = 0; $index < $warmup; $index++) {
    $operation();
}

$usageBefore = getrusage();
$memoryBefore = memory_get_usage(true);
$startedAt = hrtime(true);
$latencies = [];
$successes = 0;
$failures = 0;

for ($index = 0; $index < $operations; $index++) {
    $operationStartedAt = hrtime(true);

    try {
        $operation();
        $successes++;
    } catch (\Throwable) {
        $failures++;
    }

    $latencies[] = (hrtime(true) - $operationStartedAt) / 1_000_000;
}

$elapsedSeconds = max((hrtime(true) - $startedAt) / 1_000_000_000, 0.000001);
$usageAfter = getrusage();
$cpuSeconds = releaseCpuSeconds($usageAfter) - releaseCpuSeconds($usageBefore);
$memoryAfter = memory_get_usage(true);
$rss = is_array($usageAfter) ? ($usageAfter['ru_maxrss'] ?? 0) : 0;

foreach ($temporaryDirectories as $directory) {
    releaseRemoveDirectory($directory);
}

fwrite(STDOUT, json_encode([
    'attempted' => $operations,
    'successful' => $successes,
    'failed' => $failures,
    'elapsed_seconds' => $elapsedSeconds,
    'latencies_ms' => $latencies,
    'cpu_seconds' => max(0.0, $cpuSeconds),
    'cpu_percent' => max(0.0, ($cpuSeconds / (float) $elapsedSeconds) * 100.0),
    'memory_initial_mb' => $memoryBefore / 1_048_576,
    'memory_final_mb' => $memoryAfter / 1_048_576,
    'memory_peak_mb' => memory_get_peak_usage(true) / 1_048_576,
    'rss_peak_mb' => is_int($rss) ? $rss / (PHP_OS_FAMILY === 'Darwin' ? 1_048_576 : 1024) : 0.0,
    'files_loaded' => count(get_included_files()),
    'classes_loaded' => count(get_declared_classes()),
], JSON_THROW_ON_ERROR) . PHP_EOL);

/**
 * @return \Closure(): void
 */
function releaseArrayQueryWorkload(): \Closure
{
    $rows = [];
    for ($index = 1; $index <= 320; $index++) {
        $rows[] = [
            'id' => $index,
            'name' => 'user-' . $index,
            'group' => $index % 7,
        ];
    }

    $needles = range(1, 256);

    return static function () use ($rows, $needles): void {
        $matched = ArrayMulti::whereIn($rows, 'id', $needles, true);
        $like = ArrayMulti::whereLike($rows, 'name', 'user-%', true);
        $page = ArraySingle::paginate($rows, 4, 50);

        if (count($matched) !== 256 || count($like) !== 320 || count($page) !== 50) {
            throw new RuntimeException('Array/query release workload returned invalid data.');
        }
    };
}

/**
 * @param array<array-key,mixed>|false $usage
 * @throws RuntimeException
 */
function releaseCpuSeconds(array|false $usage): float
{
    if ($usage === false) {
        throw new RuntimeException('Unable to read process CPU usage.');
    }
    $userSeconds = $usage['ru_utime.tv_sec'] ?? null;
    $userMicros = $usage['ru_utime.tv_usec'] ?? null;
    $systemSeconds = $usage['ru_stime.tv_sec'] ?? null;
    $systemMicros = $usage['ru_stime.tv_usec'] ?? null;
    if (!is_int($userSeconds) || !is_int($userMicros) || !is_int($systemSeconds) || !is_int($systemMicros)) {
        throw new RuntimeException('Invalid process CPU usage.');
    }
    $user = (float) $userSeconds + ((float) $userMicros / 1_000_000.0);
    $system = (float) $systemSeconds + ((float) $systemMicros / 1_000_000.0);

    return $user + $system;
}

/**
 * @return \Closure(): void
 * @throws \RuntimeException
 */
function releaseConfigSnapshotWorkload(): \Closure
{
    $data = [
        'app' => [
            'service' => ['enabled' => true, 'limits' => range(1, 32)],
            'version' => 1,
        ],
    ];
    $config = new Config();
    $config->loadArray($data);

    return static function () use ($config): void {
        $config->snapshot('benchmark');
        $config->set('app.version', 2);
        if (!$config->changed('benchmark') || !$config->restore('benchmark')) {
            throw new RuntimeException('Snapshot release workload failed to restore configuration.');
        }

        if ($config->get('app.version') !== 1 || $config->changed('benchmark')) {
            throw new RuntimeException('Snapshot release workload returned invalid configuration.');
        }
    };
}

/**
 * @return \Closure(): void
 * @throws \RuntimeException
 */
function releaseDotConfigWorkload(): \Closure
{
    $rows = [];
    for ($index = 1; $index <= 64; $index++) {
        $rows[] = ['id' => $index, 'profile' => ['active' => true]];
    }

    $data = ['rows' => $rows];
    $config = new Config();
    $config->loadArray([
        'app' => [
            'name' => 'arraykit',
            'nested' => ['value' => 42],
        ],
    ]);

    return static function () use ($config, $data): void {
        $ids = DotNotation::getSafe(
            $data,
            'rows.*.id',
            maxDepth: 8,
            maxNodes: 1_000,
            throwOnTooDeep: true,
        );
        $flat = ArrayMulti::flattenGuarded(
            [['a' => 1], ['b' => 2], ['c' => 3]],
            maxDepth: 8,
            maxNodes: 32,
            throwOnTooDeep: true,
        );

        if (
            !is_array($ids) || count($ids) !== 64
            || $flat !== [1, 2, 3]
            || $config->get('app.nested.value') !== 42
        ) {
            throw new RuntimeException('Dot/config release workload returned invalid data.');
        }
    };
}

/**
 * @return \Closure(): void
 */
function releaseLazyArrayWorkload(bool $bound = false): \Closure
{
    $values = range(1, 256);
    $expected = range(6, 384, 6);
    $runtime = $bound ? RuntimeContext::standalone() : null;

    return static function () use ($values, $expected, $runtime): void {
        $collection = LazyCollection::from($values);
        $request = $runtime === null ? null : RequestContext::create($runtime);
        if ($runtime !== null) {
            $collection = $collection->withRunwire($runtime, $request);
        }

        try {
            $result = $collection
                ->mapLazy(static fn(int $value): int => $value * 2)
                ->filterLazy(static fn(int $value): bool => ($value % 3) === 0)
                ->take(64)
                ->all();
        } finally {
            $request?->complete();
        }

        if (array_values($result) !== $expected) {
            throw new RuntimeException('Lazy array release workload returned invalid data.');
        }
    };
}

/**
 * @param list<string> $temporaryDirectories
 * @return \Closure(): void
 * @throws RuntimeException
 */
function releaseLazyFileColdWorkload(array &$temporaryDirectories): \Closure
{
    [$source] = releaseLazyFileDirectories($temporaryDirectories);

    return static function () use ($source): void {
        $config = new LazyFileConfig($source);

        if (
            $config->get('app.name') !== 'arraykit'
            || $config->get('app.nested.value') !== 42
        ) {
            throw new RuntimeException('Cold lazy-file release workload returned invalid data.');
        }
    };
}

/**
 * @param list<string> $temporaryDirectories
 * @return \Closure(): void
 * @throws \RuntimeException
 * @throws \InvalidArgumentException
 */
function releaseLazyFileGeneratedWorkload(array &$temporaryDirectories): \Closure
{
    [$source, $cache] = releaseLazyFileDirectories($temporaryDirectories);

    (new LazyFileConfig($source, namespaceCacheDirectory: $cache))
        ->warmNamespaceCache('app');

    return static function () use ($cache, $source): void {
        $config = new LazyFileConfig($source, namespaceCacheDirectory: $cache);

        if (
            $config->get('app.name') !== 'arraykit'
            || $config->get('app.nested.value') !== 42
        ) {
            throw new RuntimeException('Generated lazy-file release workload returned invalid data.');
        }
    };
}

/**
 * @param list<string> $temporaryDirectories
 * @return array{0:string,1:string}
 * @throws \RuntimeException
 */
function releaseLazyFileDirectories(array &$temporaryDirectories): array
{
    $suffix = bin2hex(random_bytes(5));
    $source = sys_get_temp_dir() . '/arraykit-release-source-' . $suffix;
    $cache = sys_get_temp_dir() . '/arraykit-release-cache-' . $suffix;

    if (!mkdir($source, 0777, true) || !mkdir($cache, 0777, true)) {
        throw new RuntimeException('Unable to create release benchmark directories.');
    }

    $payload = "<?php\n\ndeclare(strict_types=1);\n\nreturn ['name' => 'arraykit', 'nested' => ['value' => 42]];\n";
    if (file_put_contents($source . '/app.php', $payload) === false) {
        throw new RuntimeException('Unable to write release benchmark config.');
    }

    $temporaryDirectories[] = $source;
    $temporaryDirectories[] = $cache;

    return [$source, $cache];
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
