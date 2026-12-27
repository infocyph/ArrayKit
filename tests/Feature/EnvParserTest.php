<?php

declare(strict_types=1);

use Infocyph\ArrayKit\ArrayKit;
use Infocyph\ArrayKit\Config\Config;
use Infocyph\ArrayKit\Config\EnvParser;

use function Infocyph\ArrayKit\dotenv;
use function Infocyph\ArrayKit\env;

it('parses common dotenv entries', function () {
    $items = EnvParser::parse(<<<'ENV'
APP_NAME=ArrayKit
APP_ENV=local # inline comment
APP_KEY=base64:abc#not-comment
EMPTY=
OPTIONAL
export CACHE_DRIVER=file
# ignored
ENV);

    expect($items)->toBe([
        'APP_NAME' => 'ArrayKit',
        'APP_ENV' => 'local',
        'APP_KEY' => 'base64:abc#not-comment',
        'EMPTY' => '',
        'OPTIONAL' => null,
        'CACHE_DRIVER' => 'file',
    ]);
});

it('parses quoted dotenv values', function () {
    $items = EnvParser::parse(<<<'ENV'
SINGLE='value # kept'
DOUBLE="line\nnext\tTabbed"
TRAILING="value" # allowed
MULTILINE="first
second"
ENV);

    expect($items)->toBe([
        'SINGLE' => 'value # kept',
        'DOUBLE' => "line\nnext\tTabbed",
        'TRAILING' => 'value',
        'MULTILINE' => "first\nsecond",
    ]);
});

it('expands dotenv variable references', function () {
    $_ENV['ARRAYKIT_EXTERNAL'] = 'external';

    try {
        $items = EnvParser::parse(<<<'ENV'
APP_NAME=ArrayKit
APP_URL="https://${APP_NAME}.test"
FROM_ENV=$ARRAYKIT_EXTERNAL
DEFAULT=${MISSING:-fallback}
ASSIGNED=${LATER:=created}
USES_ASSIGNED=$LATER
LITERAL_SINGLE='$APP_NAME'
LITERAL_DOUBLE="\$APP_NAME"
ENV);

        expect($items)->toBe([
            'APP_NAME' => 'ArrayKit',
            'APP_URL' => 'https://ArrayKit.test',
            'FROM_ENV' => 'external',
            'DEFAULT' => 'fallback',
            'ASSIGNED' => 'created',
            'USES_ASSIGNED' => 'created',
            'LITERAL_SINGLE' => '$APP_NAME',
            'LITERAL_DOUBLE' => '$APP_NAME',
        ]);
    } finally {
        unset($_ENV['ARRAYKIT_EXTERNAL']);
    }
});

it('can parse raw dotenv values without variable expansion', function () {
    $items = EnvParser::parseRaw(<<<'ENV'
APP_NAME=ArrayKit
APP_URL="https://${APP_NAME}.test"
LITERAL="\$APP_NAME"
ENV);

    expect($items)->toBe([
        'APP_NAME' => 'ArrayKit',
        'APP_URL' => 'https://${APP_NAME}.test',
        'LITERAL' => '$APP_NAME',
    ]);
});

it('supports hash-prefixed values', function () {
    expect(EnvParser::parse(<<<'ENV'
HEX_COLOR=#FF5733
ENV))->toBe([
        'HEX_COLOR' => '#FF5733',
    ]);
});

it('rejects malformed dotenv entries', function () {
    expect(fn() => EnvParser::parse('1INVALID=value'))->toThrow(UnexpectedValueException::class)
        ->and(fn() => EnvParser::parse('BROKEN="value'))->toThrow(UnexpectedValueException::class)
        ->and(fn() => EnvParser::parse('BROKEN="value" extra'))->toThrow(UnexpectedValueException::class)
        ->and(fn() => EnvParser::parse('SPACED=needs quotes'))->toThrow(UnexpectedValueException::class)
        ->and(fn() => EnvParser::parse("BAD=\0value"))->toThrow(UnexpectedValueException::class)
        ->and(fn() => EnvParser::parse("\xEF\xBB\xBFBAD=value"))->toThrow(UnexpectedValueException::class)
        ->and(fn() => EnvParser::parse('BROKEN=${APP_NAME'))->toThrow(UnexpectedValueException::class);
});

it('redacts dotenv values from exception arguments when PHP captures them', function () {
    $previous = ini_get('zend.exception_ignore_args');
    ini_set('zend.exception_ignore_args', '0');

    try {
        EnvParser::parse('VALUE="arraykit-secret-marker');

        throw new LogicException('Expected an invalid dotenv entry.');
    } catch (UnexpectedValueException $error) {
        expect($error->getMessage())->toBe('Unclosed quoted environment value.')
            ->and(json_encode($error->getTrace(), JSON_THROW_ON_ERROR))->not->toContain('arraykit-secret-marker');
    } finally {
        ini_set('zend.exception_ignore_args', $previous === false ? '1' : $previous);
    }
});

it('rejects unsafe bytes from iterable dotenv input', function () {
    expect(fn() => EnvParser::parseLines(["\xEF\xBB\xBFAPP_NAME=ArrayKit"]))
        ->toThrow(UnexpectedValueException::class)
        ->and(fn() => EnvParser::parseLines(["APP_NAME=Array\0Kit"]))
        ->toThrow(UnexpectedValueException::class);
});

it('rejects circular dotenv variable references', function () {
    $_ENV['A'] = 'external';

    try {
        expect(fn() => EnvParser::parse("A=\$B\nB=\$A\n"))->toThrow(UnexpectedValueException::class)
            ->and(fn() => EnvParser::parse('A=$A'))->toThrow(UnexpectedValueException::class);
    } finally {
        unset($_ENV['A']);
    }
});

it('bounds dotenv input bytes and stops pulling an oversized line iterable', function () {
    $twoMiB = 2 * 1024 * 1024;
    $read = 0;
    $lines = static function () use (&$read, $twoMiB): Generator {
        $read++;
        yield '#' . str_repeat('x', $twoMiB - 1);
        $read++;
        yield '# over the input limit';
        $read++;
        yield 'UNREACHED=value';
    };

    expect(EnvParser::parseRaw('#' . str_repeat('x', $twoMiB - 1)))->toBe([])
        ->and(fn() => EnvParser::parseRaw('#' . str_repeat('x', $twoMiB)))
        ->toThrow(UnexpectedValueException::class, 'exceeds 2 MiB')
        ->and(fn() => EnvParser::parseLines($lines()))
        ->toThrow(UnexpectedValueException::class, 'exceeds 2 MiB')
        ->and($read)->toBe(2);
});

it('bounds dotenv line count and distinct declarations before expansion', function () {
    $entries = static function (): Generator {
        for ($index = 0; $index <= 8192; $index++) {
            yield "ENTRY_{$index}=yes";
        }
    };

    expect(fn() => EnvParser::parseLinesRaw($entries()))
        ->toThrow(UnexpectedValueException::class, '8192 distinct variables')
        ->and(fn() => EnvParser::parse(str_repeat("#\n", 16385)))
        ->toThrow(UnexpectedValueException::class, '16384 physical lines');
});

it('rejects acyclic depth and amplification before returning dotenv values', function () {
    $chain = '';
    for ($index = 0; $index < 64; $index++) {
        $chain .= "LEVEL_{$index}=\$LEVEL_" . ($index + 1) . "\n";
    }
    $chain .= 'LEVEL_64=terminal';

    $dag = "BLOCK_0=xx\n";
    for ($index = 1; $index <= 20; $index++) {
        $previous = '${BLOCK_' . ($index - 1) . '}';
        $dag .= "BLOCK_{$index}={$previous}{$previous}\n";
    }

    expect(fn() => EnvParser::parse($chain))
        ->toThrow(UnexpectedValueException::class, '64 nested values')
        ->and(fn() => EnvParser::parse($dag))
        ->toThrow(UnexpectedValueException::class, '1 MiB for a single value');
});

it('bounds aggregate dotenv expansion across individually valid values', function () {
    $input = 'SEED=' . str_repeat('s', 1024 * 1024) . "\n";
    for ($index = 1; $index <= 8; $index++) {
        $input .= "COPY_{$index}=\$SEED\n";
    }

    expect(fn() => EnvParser::parse($input))
        ->toThrow(UnexpectedValueException::class, '8 MiB of aggregate output');
});

it('loads and merges dotenv files into config', function () {
    $path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'arraykit-env-' . uniqid('', true) . '.env';
    file_put_contents($path, "APP_NAME=ArrayKit\nAPP_ENV=local\n");

    try {
        $config = new Config();

        expect($config->loadEnvFile($path))->toBeTrue()
            ->and($config->get('APP_NAME'))->toBe('ArrayKit')
            ->and($config->loadEnvFile($path))->toBeFalse();

        $config->mergeEnvFile($path);

        expect($config->get('APP_ENV'))->toBe('local');
    } finally {
        if (is_file($path)) {
            unlink($path);
        }
    }
});

it('exposes the dotenv parser from the facade', function () {
    expect(ArrayKit::dotenv()->parse("APP_NAME=ArrayKit\n"))->toBe([
        'APP_NAME' => 'ArrayKit',
    ]);
});

it('exposes the dotenv parser from the namespaced helper', function () {
    expect(dotenv()->parse("APP_NAME=ArrayKit\n"))->toBe([
        'APP_NAME' => 'ArrayKit',
    ]);
});

it('reads current environment values from the namespaced helper and facade', function () {
    $_ENV['ARRAYKIT_ENV_HELPER'] = 'from-env';

    try {
        expect(env('ARRAYKIT_ENV_HELPER'))->toBe('from-env')
            ->and(env('ARRAYKIT_MISSING', 'fallback'))->toBe('fallback')
            ->and(ArrayKit::env()->get('ARRAYKIT_ENV_HELPER'))->toBe('from-env')
            ->and(ArrayKit::env()->has('ARRAYKIT_ENV_HELPER'))->toBeTrue();
    } finally {
        unset($_ENV['ARRAYKIT_ENV_HELPER']);
    }
});
