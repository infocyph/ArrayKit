#!/usr/bin/env bash
set -euo pipefail

workspace=$(mktemp -d "${RUNNER_TEMP:-${TMPDIR:-/tmp}}/arraykit-external.XXXXXX")
trap 'rm -rf -- "$workspace"' EXIT

composer archive --format=zip --dir="$workspace" --file=arraykit --no-interaction
unzip -q "$workspace/arraykit.zip" -d "$workspace/package"
cd "$workspace"
composer init --name=arraykit/external-consumer --require='infocyph/arraykit:dev-candidate as 5.5.0' --no-interaction
composer config repositories.arraykit '{"type":"path","url":"package","options":{"symlink":false,"versions":{"infocyph/arraykit":"dev-candidate"}}}'
composer require --no-interaction --prefer-dist --no-progress \
    'infocyph/dblayer:6.41.1' 'symfony/dotenv:^7.4' 'vlucas/phpdotenv:^5.6' \
    'illuminate/collections:^13.0' 'doctrine/collections:^2.4'

php -d opcache.enable_cli=1 <<'PHP'
<?php

declare(strict_types=1);

use Composer\InstalledVersions;
use Doctrine\Common\Collections\ArrayCollection;
use Infocyph\ArrayKit\Collection\Collection;
use Infocyph\ArrayKit\Collection\LazyCollection;
use Infocyph\ArrayKit\Config\EnvParser;
use Infocyph\DBLayer\Connection\Connection;
use Infocyph\DBLayer\Connection\ConnectionConfig;
use Symfony\Component\Dotenv\Dotenv as SymfonyDotenv;

require 'vendor/autoload.php';

foreach (['infocyph/arraykit', 'infocyph/dblayer', 'symfony/dotenv', 'vlucas/phpdotenv', 'illuminate/collections', 'doctrine/collections'] as $package) {
    echo $package, ' ', InstalledVersions::getPrettyVersion($package), ' ', InstalledVersions::getReference($package), PHP_EOL;
}

$input = <<<'ENV'
ARRAYKIT_HOST=example.test
ARRAYKIT_URL="https://${ARRAYKIT_HOST}/api"
ARRAYKIT_LABEL='literal # value'
ARRAYKIT_EMPTY=
ENV;
$expected = ['ARRAYKIT_HOST' => 'example.test', 'ARRAYKIT_URL' => 'https://example.test/api', 'ARRAYKIT_LABEL' => 'literal # value', 'ARRAYKIT_EMPTY' => ''];
if (EnvParser::parse($input) !== $expected || new SymfonyDotenv()->parse($input) !== $expected || Dotenv\Dotenv::parse($input) !== $expected) {
    throw new RuntimeException('Dotenv parsers disagree on the supported common grammar.');
}

$forward = 'ARRAYKIT_FORWARD=${ARRAYKIT_LATER}' . "\nARRAYKIT_LATER=value";
if (EnvParser::parse($forward)['ARRAYKIT_FORWARD'] !== 'value') {
    throw new RuntimeException('ArrayKit must preserve forward reference resolution.');
}
echo 'Forward reference comparison: ', json_encode([
    'arraykit' => EnvParser::parse($forward)['ARRAYKIT_FORWARD'],
    'symfony' => new SymfonyDotenv()->parse($forward)['ARRAYKIT_FORWARD'],
    'phpdotenv' => Dotenv\Dotenv::parse($forward)['ARRAYKIT_FORWARD'],
], JSON_THROW_ON_ERROR), PHP_EOL;

$connection = new Connection(ConnectionConfig::fromArray(['driver' => 'sqlite', 'database' => ':memory:']), 'arraykit-interop');
try {
    $connection->statement('CREATE TABLE report_rows (id INTEGER PRIMARY KEY, score INTEGER NOT NULL)');
    $connection->statement('INSERT INTO report_rows VALUES (1, 10), (2, 20), (3, 30)');
    $rows = $connection->table('report_rows')->lazyCollection(2);
    $read = $rows->filterLazy(static fn(array $row): bool => $row['id'] > 1)->mapLazy(static fn(array $row): int => $row['score']);
    $heapBefore = memory_get_usage(true);
    $startedAt = hrtime(true);
    for ($iteration = 0; $iteration < 100; $iteration++) {
        if (array_values($read->allBounded(2)) !== [20, 30]) {
            throw new RuntimeException('DBLayer renewable ArrayKit consumer returned incorrect rows.');
        }
    }
    echo 'DBLayer SQLite: ', json_encode([
        'traversals' => 100,
        'elapsed_ms' => (hrtime(true) - $startedAt) / 1_000_000,
        'heap_growth_bytes' => memory_get_usage(true) - $heapBefore,
        'process_rss_peak_kib' => PHP_OS_FAMILY === 'Linux' ? (getrusage()['ru_maxrss'] ?? null) : null,
    ], JSON_THROW_ON_ERROR), PHP_EOL;
} finally {
    $connection->disconnect();
}

foreach ([32, 2048] as $size) {
    $input = array_map(static fn(int $value): int => $value - 10, range(0, $size - 1));
    $keep = static fn(int $value): bool => $value > 0 && $value % 2 === 0;
    $map = static fn(int $value): int => $value * 2;
    $expected = array_map($map, array_filter($input, $keep));
    $stream = static function () use ($input, $keep, $map): Generator {
        foreach ($input as $key => $value) {
            if ($keep($value)) {
                yield $key => $map($value);
            }
        }
    };
    $engines = [
        'native' => static fn(): array => array_map($map, array_filter($input, $keep)),
        'native-generator' => static fn(): array => iterator_to_array($stream()),
        'arraykit' => static fn(): array => Collection::make($input)->filter($keep)->map($map)->all(),
        'arraykit-lazy' => static fn(): array => LazyCollection::from($input)->filterLazy($keep)->mapLazy($map)->all(),
        'illuminate' => static fn(): array => new Illuminate\Support\Collection($input)->filter($keep)->map($map)->all(),
        'doctrine' => static fn(): array => new ArrayCollection($input)->filter($keep)->map($map)->toArray(),
    ];
    foreach ($engines as $engine => $work) {
        $samples = [];
        for ($sample = 0; $sample < 3; $sample++) {
            $start = hrtime(true);
            for ($iteration = 0; $iteration < 100; $iteration++) {
                if ($work() !== $expected) {
                    throw new RuntimeException("Incorrect collection output from $engine.");
                }
            }
            $samples[] = (hrtime(true) - $start) / 100;
        }
        sort($samples);
        echo "$engine filter/map at $size entries: {$samples[1]} ns/op median", PHP_EOL;
    }
}
PHP
