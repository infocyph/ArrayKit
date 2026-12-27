#!/usr/bin/env bash
set -euo pipefail

workspace=$(mktemp -d "${RUNNER_TEMP:-${TMPDIR:-/tmp}}/arraykit-consumers.XXXXXX")
trap 'rm -rf -- "$workspace"' EXIT

composer archive --format=zip --dir="$workspace" --file=arraykit --no-interaction
unzip -q "$workspace/arraykit.zip" -d "$workspace/package"
diff -qr src "$workspace/package/src"
cmp composer.json "$workspace/package/composer.json"

for excluded in .github benchmarks build docs examples graphify-out tests vendor composer.lock; do
    if [[ -e "$workspace/package/$excluded" ]]; then
        echo "Unexpected package entry: $excluded" >&2
        exit 1
    fi
done

for runwire in none 4.0.1 4.2 5.0; do
    consumer="$workspace/runwire-$runwire"
    mkdir "$consumer"
    (
        cd "$consumer"
        composer init --name=arraykit/consumer --require=infocyph/arraykit:dev-candidate --no-interaction
        composer config repositories.arraykit '{"type":"path","url":"../package","options":{"symlink":false,"versions":{"infocyph/arraykit":"dev-candidate"}}}'
        if [[ "$runwire" != none ]]; then
            composer require "infocyph/runwire:$runwire" --no-update --no-interaction
        fi
        composer update --no-dev --prefer-dist --classmap-authoritative --no-interaction --no-progress

        ARRAYKIT_EXPECTED_RUNWIRE="$runwire" php <<'PHP'
<?php

declare(strict_types=1);

use Composer\InstalledVersions;
use Infocyph\ArrayKit\Collection\LazyCollection;
use Infocyph\Runwire\Exception\CancelledException;
use Infocyph\Runwire\RequestContext;
use Infocyph\Runwire\Runtime\Enum\CancellationReason;
use Infocyph\Runwire\RuntimeContext;

require 'vendor/autoload.php';

$expected = getenv('ARRAYKIT_EXPECTED_RUNWIRE');
$installed = InstalledVersions::isInstalled('infocyph/runwire')
    ? InstalledVersions::getPrettyVersion('infocyph/runwire')
    : 'none';
if ($installed !== $expected) {
    throw new RuntimeException("Expected Runwire $expected, installed $installed.");
}

$rows = LazyCollection::from(['a' => 2, 'b' => 3])->mapLazy(static fn (int $value): int => $value * 2);
if ($rows->all() !== ['a' => 4, 'b' => 6]) {
    throw new RuntimeException('The packaged lazy pipeline returned incorrect output.');
}

if ($installed !== 'none') {
    $runtime = RuntimeContext::standalone();
    $request = RequestContext::create($runtime);
    $bound = $rows->withRunwire($runtime, request: $request, checkpointEvery: 1);
    if ($bound->all() !== ['a' => 4, 'b' => 6] || $request->completed()) {
        throw new RuntimeException('The packaged binding changed the output or completed the host request.');
    }

    $request->cancel(CancellationReason::HOST_CANCELLED);
    try {
        $bound->all();
        throw new RuntimeException('The packaged binding ignored host cancellation.');
    } catch (CancelledException) {
        $request->complete();
    }
}

echo 'Packaged consumer verified with Runwire ', $installed, PHP_EOL;
PHP
    )
done
