<?php

declare(strict_types=1);

use Infocyph\ArrayKit\Config\LazyFileConfig;
use Infocyph\ArrayKit\Config\Support\Environment;

/** @param array<array-key, mixed> $contents */
function lazyConfigWriteArrayFile(string $directory, string $name, array $contents): void
{
    $export = var_export($contents, true);
    file_put_contents(
        $directory . DIRECTORY_SEPARATOR . $name . '.php',
        "<?php\n\nreturn {$export};\n",
    );
}

function lazyConfigDeleteDirectory(string $directory): void
{
    if (!is_dir($directory)) {
        return;
    }

    $entries = scandir($directory);
    if ($entries === false) {
        return;
    }

    foreach ($entries as $entry) {
        if ($entry === '.' || $entry === '..') {
            continue;
        }

        $path = $directory . DIRECTORY_SEPARATOR . $entry;

        if (is_dir($path)) {
            lazyConfigDeleteDirectory($path);

            continue;
        }

        unlink($path);
    }

    rmdir($directory);
}

/**
 * @return array<array-key, mixed>
 * @throws UnexpectedValueException
 */
function lazyConfigItems(LazyFileConfig $config): array
{
    $items = new ReflectionProperty($config, 'items')->getValue($config);
    if (!is_array($items)) {
        throw new UnexpectedValueException('Expected array configuration items.');
    }

    return $items;
}

function lazyConfigActiveCacheDirectory(string $directory): string
{
    $pointer = $directory . DIRECTORY_SEPARATOR . '.arraykit-generation';
    if (!is_file($pointer)) {
        return $directory;
    }

    $generation = trim((string) file_get_contents($pointer));
    $active = $directory . DIRECTORY_SEPARATOR . $generation;

    return is_dir($active) ? $active : $directory;
}

/**
 * @return array<string, scalar|null>
 */
function lazyConfigFlatIndex(string $directory): array
{
    $path = lazyConfigActiveCacheDirectory($directory)
        . DIRECTORY_SEPARATOR
        . '.arraykit-flat.php';

    if (!is_file($path)) {
        return [];
    }

    /** @var array<string, scalar|null> $index */
    $index = include $path;

    return $index;
}

beforeEach(function () {
    $this->configPath = sys_get_temp_dir()
        . DIRECTORY_SEPARATOR
        . 'arraykit-lazy-config-'
        . uniqid('', true);

    $this->cachePath = sys_get_temp_dir()
        . DIRECTORY_SEPARATOR
        . 'arraykit-lazy-cache-'
        . uniqid('', true);

    mkdir($this->configPath, 0777, true);
    mkdir($this->cachePath, 0777, true);
});

afterEach(function () {
    lazyConfigDeleteDirectory($this->configPath);
    lazyConfigDeleteDirectory($this->cachePath);
});

it('keeps the active generation when an unchanged copied namespace is invalid', function () {
    lazyConfigWriteArrayFile($this->configPath, 'app', ['version' => 1]);
    lazyConfigWriteArrayFile($this->configPath, 'db', ['driver' => 'sqlite']);
    $config = new LazyFileConfig($this->configPath, namespaceCacheDirectory: $this->cachePath);
    $config->warmNamespaceCache();
    $pointer = file_get_contents($this->cachePath . '/.arraykit-generation');
    file_put_contents(lazyConfigActiveCacheDirectory($this->cachePath) . '/db.php', "<?php\nreturn false;\n");
    lazyConfigWriteArrayFile($this->configPath, 'app', ['version' => 2]);

    expect(fn() => $config->warmNamespaceCache('app'))->toThrow(UnexpectedValueException::class, 'must return an array');
    expect(file_get_contents($this->cachePath . '/.arraykit-generation'))->toBe($pointer)
        ->and($config->get('app.version'))->toBe(1);
});

it('preserves per-match default callbacks through the protected namespace reader', function () {
    lazyConfigWriteArrayFile($this->configPath, 'app', ['rows' => [[], []]]);
    $config = new class ($this->configPath) extends LazyFileConfig {
        /**
         * @throws InvalidArgumentException
         * @throws UnexpectedValueException
         */
        public function readPath(string $path, mixed $default): mixed
        {
            return $this->getPath($path, $default);
        }
    };
    $calls = 0;
    $default = function () use (&$calls): int {
        return ++$calls;
    };
    expect($config->readPath('app.rows.*.missing', $default))->toBe([1, 2])
        ->and($calls)->toBe(2)
        ->and($config->readPath('absent.value', $default))->toBe(3);
});

it('loads only the first namespace file on first dot-path access', function () {
    lazyConfigWriteArrayFile($this->configPath, 'db', ['host' => 'localhost', 'port' => 3306]);
    lazyConfigWriteArrayFile($this->configPath, 'app', ['name' => 'ArrayKit']);

    $config = new LazyFileConfig($this->configPath);

    expect($config->get('db.host'))->toBe('localhost')
        ->and(array_keys(lazyConfigItems($config)))->toBe(['db']);
});

it('returns full namespace array when key contains only the first segment', function () {
    lazyConfigWriteArrayFile($this->configPath, 'db', ['host' => 'localhost', 'port' => 3306]);

    $config = new LazyFileConfig($this->configPath);

    expect($config->get('db'))->toBe(['host' => 'localhost', 'port' => 3306]);
});

it('can preload selected namespaces for faster first access', function () {
    lazyConfigWriteArrayFile($this->configPath, 'db', ['host' => 'localhost']);
    lazyConfigWriteArrayFile($this->configPath, 'app', ['name' => 'ArrayKit']);

    $config = new LazyFileConfig($this->configPath);
    $config->preload('db');

    expect($config->isLoaded('db'))->toBeTrue()
        ->and($config->isLoaded('app'))->toBeFalse()
        ->and($config->get('db.host'))->toBe('localhost');
});

it('tracks resolved namespaces for observability', function () {
    lazyConfigWriteArrayFile($this->configPath, 'db', ['host' => 'localhost']);
    lazyConfigWriteArrayFile($this->configPath, 'cache', ['driver' => 'file']);

    $config = new LazyFileConfig($this->configPath);
    $config->preload(['db', 'cache']);

    $loaded = $config->loadedNamespaces();
    sort($loaded);

    expect($loaded)->toBe(['cache', 'db']);
});

it('supports loaded() alias for namespace checks', function () {
    lazyConfigWriteArrayFile($this->configPath, 'db', ['host' => 'localhost']);

    $config = new LazyFileConfig($this->configPath);
    $config->get('db.host');

    expect($config->loaded('db'))->toBeTrue()
        ->and($config->loaded('app'))->toBeFalse();
});

it('loads all requested namespaces for multi-key lookup', function () {
    lazyConfigWriteArrayFile($this->configPath, 'db', ['host' => 'localhost']);
    lazyConfigWriteArrayFile($this->configPath, 'app', ['name' => 'ArrayKit']);

    $config = new LazyFileConfig($this->configPath);

    expect($config->get(['db.host', 'app.name']))->toBe([
        'db.host' => 'localhost',
        'app.name' => 'ArrayKit',
    ]);

    $keys = array_keys(lazyConfigItems($config));
    sort($keys);
    expect($keys)->toBe(['app', 'db']);
});

it('merges lazy-loaded defaults with runtime overrides', function () {
    lazyConfigWriteArrayFile($this->configPath, 'db', [
        'host' => 'localhost',
        'port' => 3306,
        'options' => [
            'ssl' => false,
            'timeout' => 5,
        ],
    ]);

    $config = new LazyFileConfig($this->configPath);
    $config->set('db.host', 'db.internal');
    $config->set('db.options.timeout', 10);

    expect($config->get('db'))->toBe([
        'host' => 'db.internal',
        'port' => 3306,
        'options' => [
            'ssl' => false,
            'timeout' => 10,
        ],
    ]);
});

it('throws if full config retrieval is requested without a key', function () {
    lazyConfigWriteArrayFile($this->configPath, 'app', ['name' => 'ArrayKit']);

    $config = new LazyFileConfig($this->configPath);

    expect(static fn(): mixed => $config->get())->toThrow(RuntimeException::class)
        ->and(fn() => $config->all())->toThrow(RuntimeException::class);
});

it('returns default for missing namespace file without side effects', function () {
    $config = new LazyFileConfig($this->configPath);

    expect($config->get('cache.driver', 'file'))->toBe('file')
        ->and(lazyConfigItems($config))->toBe([]);
});

it('evaluates closure defaults for missing or non-array nested paths', function () {
    $config = new LazyFileConfig($this->configPath, items: [
        'db' => 'scalar',
    ]);

    expect($config->get('cache.driver', fn() => 'file'))->toBe('file')
        ->and($config->get('db.host', fn() => 'fallback-host'))->toBe('fallback-host');
});

it('throws when a namespace file does not return an array', function () {
    file_put_contents(
        $this->configPath . DIRECTORY_SEPARATOR . 'db.php',
        "<?php\n\nreturn 'invalid';\n",
    );

    $config = new LazyFileConfig($this->configPath);

    expect(static fn(): mixed => $config->get('db.host'))->toThrow(UnexpectedValueException::class);
});

it('can retry a namespace after its invalid file is corrected', function () {
    file_put_contents(
        $this->configPath . DIRECTORY_SEPARATOR . 'db.php',
        "<?php\n\nreturn 'invalid';\n",
    );

    $config = new LazyFileConfig($this->configPath);

    expect(static fn(): mixed => $config->get('db.host'))->toThrow(UnexpectedValueException::class);

    lazyConfigWriteArrayFile($this->configPath, 'db', ['host' => 'localhost']);

    expect($config->get('db.host'))->toBe('localhost');
});

it('throws for invalid preload namespaces', function () {
    $config = new LazyFileConfig($this->configPath);

    expect(fn() => $config->preload('invalid.namespace'))->toThrow(InvalidArgumentException::class);
});

it('supports hook-aware lazy get and set variants', function () {
    lazyConfigWriteArrayFile($this->configPath, 'db', ['host' => 'localhost']);

    $config = new LazyFileConfig($this->configPath);
    $config->onSet('db.host', static fn(string $value): string => strtoupper($value));
    $config->onGet('db.host', static fn(string $value): string => strtolower($value));

    $config->setWithHooks('db.host', 'INTERNAL');

    expect($config->get('db.host'))->toBe('INTERNAL')
        ->and($config->getWithHooks('db.host'))->toBe('internal');
});

it('supports hook-aware lazy bulk operations', function () {
    lazyConfigWriteArrayFile($this->configPath, 'db', ['host' => 'localhost', 'port' => 3306]);

    $config = new LazyFileConfig($this->configPath);
    $config->onSet('db.host', static fn(string $value): string => strtoupper($value));
    $config->onGet('db.host', static fn(string $value): string => strtolower($value));

    $config->setWithHooks([
        'db.host' => 'INTERNAL',
        'db.port' => 5432,
    ]);

    expect($config->getWithHooks(['db.host', 'db.port']))->toBe([
        'db.host' => 'internal',
        'db.port' => 5432,
    ]);
});

it('supports replace/reload and required key access in lazy config', function () {
    lazyConfigWriteArrayFile($this->configPath, 'db', ['host' => 'localhost']);

    $config = new LazyFileConfig($this->configPath);
    $config->get('db.host');

    $config->replace(['app' => ['name' => 'ArrayKit']]);
    expect($config->get('app.name'))->toBe('ArrayKit')
        ->and($config->getOrFail('app.name'))->toBe('ArrayKit')
        ->and(static fn(): mixed => $config->getOrFail('queue.driver'))->toThrow(OutOfBoundsException::class);

    $config->reload(['cache' => ['driver' => 'file']]);
    expect($config->get('cache.driver'))->toBe('file');
});

it('treats seeded in-memory namespaces as already resolved', function () {
    lazyConfigWriteArrayFile($this->configPath, 'app', ['name' => 'from-file', 'debug' => true]);

    $config = new LazyFileConfig($this->configPath, items: [
        'app' => ['name' => 'from-memory'],
    ]);

    expect($config->loaded('app'))->toBeTrue()
        ->and($config->get('app'))->toBe(['name' => 'from-memory']);
});

it('does not re-merge namespace files after replace merge or reload with in-memory data', function () {
    lazyConfigWriteArrayFile($this->configPath, 'app', [
        'name' => 'from-file',
        'debug' => true,
    ]);

    $config = new LazyFileConfig($this->configPath);

    $config->replace([
        'app' => ['name' => 'replaced'],
    ]);
    expect($config->get('app'))->toBe(['name' => 'replaced']);

    $config->merge([
        'cache' => ['driver' => 'array'],
    ]);
    expect($config->get('cache'))->toBe(['driver' => 'array']);

    $config->reload([
        'app' => ['name' => 'reloaded'],
    ]);
    expect($config->get('app'))->toBe(['name' => 'reloaded']);
});

it('keeps loaded namespaces synchronized after in-memory state changes', function () {
    $config = new LazyFileConfig($this->configPath);

    $config->loadArray(['app' => ['name' => 'ArrayKit']]);
    expect($config->loaded('app'))->toBeTrue();

    $config->snapshot('before-replace');
    $config->replace(['cache' => ['driver' => 'file']]);
    expect($config->loaded('app'))->toBeFalse()
        ->and($config->loaded('cache'))->toBeTrue();

    $config->restore('before-replace');
    expect($config->loaded('app'))->toBeTrue()
        ->and($config->loaded('cache'))->toBeFalse();
});

it('supports namespace cache warmup and fallback retrieval', function () {
    lazyConfigWriteArrayFile($this->configPath, 'db', [
        'host' => 'localhost',
        'port' => 3306,
        'options' => ['timeout' => 5],
    ]);

    $config = new LazyFileConfig($this->configPath);
    $config->namespaceCache($this->cachePath)->warmNamespaceCache('db');

    unlink($this->configPath . DIRECTORY_SEPARATOR . 'db.php');

    $fresh = new LazyFileConfig($this->configPath, namespaceCacheDirectory: $this->cachePath);

    expect($fresh->get('db.host'))->toBe('localhost')
        ->and($fresh->get('db.port'))->toBe(3306)
        ->and($fresh->get('db.options'))->toBe(['timeout' => 5]);
});

it('flushes only files owned by the namespace cache', function () {
    lazyConfigWriteArrayFile($this->configPath, 'db', ['host' => 'localhost']);
    file_put_contents($this->cachePath . DIRECTORY_SEPARATOR . 'keep.txt', 'unrelated');

    $config = new LazyFileConfig($this->configPath, namespaceCacheDirectory: $this->cachePath);
    $config->warmNamespaceCache('db')->flushNamespaceCache();

    $active = lazyConfigActiveCacheDirectory($this->cachePath);

    expect(is_file($this->cachePath . DIRECTORY_SEPARATOR . 'keep.txt'))->toBeTrue()
        ->and(is_file($active . DIRECTORY_SEPARATOR . 'db.php'))->toBeFalse()
        ->and(lazyConfigFlatIndex($this->cachePath))->toBe([]);
});

it('materializes environment references and closures when warming namespace cache', function () {
    $_ENV['ARRAYKIT_LAZY_CACHE_HOST'] = 'lazy-cache.internal';

    $config = new LazyFileConfig($this->configPath, items: [
        'db' => [
            'host' => Environment::ref('ARRAYKIT_LAZY_CACHE_HOST', 'localhost'),
            'port' => fn(): int => 3306,
        ],
    ], namespaceCacheDirectory: $this->cachePath);

    try {
        $config->warmNamespaceCache('db');

        unset($_ENV['ARRAYKIT_LAZY_CACHE_HOST']);

        $fresh = new LazyFileConfig($this->configPath, namespaceCacheDirectory: $this->cachePath);

        expect($fresh->get('db.host'))->toBe('lazy-cache.internal')
            ->and($fresh->get('db.port'))->toBe(3306);
    } finally {
        unset($_ENV['ARRAYKIT_LAZY_CACHE_HOST']);
    }
});

it('writes a flat leaf index containing only final scalar values', function () {
    lazyConfigWriteArrayFile($this->configPath, 'db', [
        'host' => 'localhost',
        'port' => 3306,
        'options' => ['timeout' => 5],
        'replicas' => ['db-1', 'db-2'],
    ]);

    $config = new LazyFileConfig($this->configPath, namespaceCacheDirectory: $this->cachePath);
    $config->warmNamespaceCache('db');

    expect(lazyConfigFlatIndex($this->cachePath))->toBe([
        'db.host' => 'localhost',
        'db.options.timeout' => 5,
        'db.port' => 3306,
        'db.replicas.0' => 'db-1',
        'db.replicas.1' => 'db-2',
    ]);
});

it('excludes path-sensitive keys from the flat leaf index and falls back to namespace data', function () {
    lazyConfigWriteArrayFile($this->configPath, 'app', [
        'safe' => 'indexed',
        'literal.key' => 'namespace',
        '*' => 'wildcard',
        '{first}' => 'selector',
    ]);

    $config = new LazyFileConfig($this->configPath, namespaceCacheDirectory: $this->cachePath);
    $config->warmNamespaceCache('app');

    expect(lazyConfigFlatIndex($this->cachePath))->toBe(['app.safe' => 'indexed']);

    $fresh = new LazyFileConfig($this->configPath, namespaceCacheDirectory: $this->cachePath);
    expect($fresh->get('app.literal\\.key'))->toBe('namespace')
        ->and($fresh->loaded('app'))->toBeTrue();
});

it('can atomically replace existing namespace and flat cache files', function () {
    lazyConfigWriteArrayFile($this->configPath, 'app', ['version' => 1]);
    $config = new LazyFileConfig($this->configPath, namespaceCacheDirectory: $this->cachePath);
    $config->warmNamespaceCache('app');

    $config->replace(['app' => ['version' => 2]]);
    $config->warmNamespaceCache('app');

    $fresh = new LazyFileConfig($this->configPath, namespaceCacheDirectory: $this->cachePath);
    expect($fresh->get('app.version'))->toBe(2)
        ->and(lazyConfigFlatIndex($this->cachePath))->toBe(['app.version' => 2]);
});

it('keeps namespace and flat cache rebuilds coherent across two processes', function () {
    lazyConfigWriteArrayFile($this->configPath, 'app', ['version' => 1, 'name' => 'ArrayKit']);

    $worker = <<<'PHP'
require '__AUTOLOAD__';
$config = new \Infocyph\ArrayKit\Config\LazyFileConfig('__CONFIG__', namespaceCacheDirectory: '__CACHE__');
for ($index = 0; $index < 20; $index++) {
    if (__FLUSH__) {
        $config->flushNamespaceCache('app');
    }
    $config->warmNamespaceCache('app');
}
PHP;
    $replacements = [
        '__AUTOLOAD__' => addslashes(dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php'),
        '__CONFIG__' => addslashes($this->configPath),
        '__CACHE__' => addslashes($this->cachePath),
    ];
    $warmCode = strtr($worker, [...$replacements, '__FLUSH__' => 'false']);
    $flushCode = strtr($worker, [...$replacements, '__FLUSH__' => 'true']);
    $descriptors = [1 => ['pipe', 'w'], 2 => ['pipe', 'w']];

    $warm = proc_open([PHP_BINARY, '-r', $warmCode], $descriptors, $warmPipes);
    $flush = proc_open([PHP_BINARY, '-r', $flushCode], $descriptors, $flushPipes);
    if ($warm === false || $flush === false) {
        foreach ([$warm, $flush] as $process) {
            if (is_resource($process)) {
                proc_terminate($process);
                proc_close($process);
            }
        }

        throw new RuntimeException('Failed to start cache fixture workers.');
    }

    $warmError = stream_get_contents($warmPipes[2]);
    $flushError = stream_get_contents($flushPipes[2]);
    foreach ([...$warmPipes, ...$flushPipes] as $pipe) {
        fclose($pipe);
    }

    expect(proc_close($warm))->toBe(0, $warmError === false ? 'Failed to read warm worker stderr' : $warmError)
        ->and(proc_close($flush))->toBe(0, $flushError === false ? 'Failed to read flush worker stderr' : $flushError);

    $fresh = new LazyFileConfig($this->configPath, namespaceCacheDirectory: $this->cachePath);
    expect($fresh->get('app.version'))->toBe(1)
        ->and($fresh->get('app.name'))->toBe('ArrayKit')
        ->and(lazyConfigFlatIndex($this->cachePath))->toBe([
            'app.name' => 'ArrayKit',
            'app.version' => 1,
        ]);
});

it('can resolve exact scalar paths from the flat index when namespace structure is unavailable', function () {
    lazyConfigWriteArrayFile($this->configPath, 'db', [
        'host' => 'localhost',
        'options' => ['timeout' => 5],
    ]);

    $config = new LazyFileConfig($this->configPath, namespaceCacheDirectory: $this->cachePath);
    $config->warmNamespaceCache('db');

    unlink($this->configPath . DIRECTORY_SEPARATOR . 'db.php');
    unlink(lazyConfigActiveCacheDirectory($this->cachePath) . DIRECTORY_SEPARATOR . 'db.php');

    $fresh = new LazyFileConfig($this->configPath, namespaceCacheDirectory: $this->cachePath);

    expect($fresh->get('db.host'))->toBe('localhost')
        ->and($fresh->get('db.options.timeout'))->toBe(5)
        ->and($fresh->get('db.options', 'missing'))->toBe('missing')
        ->and($fresh->get('db', 'missing'))->toBe('missing');
});

it('reports a namespace disappearing after resolution without marking it loaded', function () {
    lazyConfigWriteArrayFile($this->configPath, 'app', ['value' => 1]);
    $config = new class ($this->configPath) extends LazyFileConfig {
        #[Override]
        protected function resolveNamespaceFile(string $namespace): ?string
        {
            $file = parent::resolveNamespaceFile($namespace);
            if ($file !== null) {
                unlink($file);
            }

            return $file;
        }
    };

    expect(static fn(): mixed => $config->get('app.value'))->toThrow(UnexpectedValueException::class, 'no longer readable');
    expect($config->isLoaded('app'))->toBeFalse();
});
