<?php

declare(strict_types=1);

namespace Infocyph\ArrayKit\Tests\Feature;

use Infocyph\ArrayKit\Array\ArrayShape;
use Infocyph\ArrayKit\Tests\Fixtures\ConfigMode;
use InvalidArgumentException;

it('compiles scoped nested types, unions, nullable values and validated defaults', function () {
    $validate = ArrayShape::compile([
        'services' => ['ports' => 'list<int|null>', 'mode' => ConfigMode::class],
        'version' => 'int|string',
        'label' => '?string',
        'notes?' => 'list<string>',
    ], defaults: ['label' => 'default'], allowUnknown: false);
    $configuration = ['services' => ['ports' => [80, null], 'mode' => ConfigMode::cases()[0]], 'version' => 1];

    expect($validate($configuration))->toBe($configuration + ['label' => 'default'])
        ->and($validate($configuration + ['label' => null]))->toBe($configuration + ['label' => null])
        ->and(fn() => $validate(['services' => $configuration['services'] + ['extra' => false], 'version' => 1]))
        ->toThrow(InvalidArgumentException::class, 'undeclared')
        ->and(fn() => $validate(['services' => ['ports' => ['80'], 'mode' => ConfigMode::cases()[0]], 'version' => 1]))
        ->toThrow(InvalidArgumentException::class, 'ports');
});

it('rejects invalid compiled rules and enforces the traversal budget', function () {
    $validate = ArrayShape::compile(['items' => 'list<int>']);

    expect(fn() => ArrayShape::compile(['value?' => 'unknown-type']))->toThrow(InvalidArgumentException::class)
        ->and(fn() => ArrayShape::compile(['value' => 'list<int'], defaults: ['value' => 1]))
        ->toThrow(InvalidArgumentException::class)
        ->and(fn() => ArrayShape::compile(['value' => 'int'], defaults: ['value' => 'bad']))
        ->toThrow(InvalidArgumentException::class, 'shape type')
        ->and(fn() => $validate(['items' => array_fill(0, 100000, 1)]))
        ->toThrow(InvalidArgumentException::class, 'node budget');
});

it('validates basic array shapes', function () {
    $row = [
        'id' => 10,
        'email' => 'a@example.com',
        'roles' => ['admin', 'editor'],
    ];

    expect(ArrayShape::require($row, [
        'id' => 'int',
        'email' => 'string',
        'roles' => 'list<string>',
    ]))->toBe($row);
});

it('supports optional shape keys and throws on mismatches', function () {
    $row = [
        'id' => 10,
        'email' => 'a@example.com',
    ];

    expect(ArrayShape::require($row, [
        'id' => 'int',
        'email' => 'string',
        'roles?' => 'list<string>',
    ]))->toBe($row)
        ->and(fn() => ArrayShape::require($row, ['id' => 'string']))->toThrow(InvalidArgumentException::class);
});
