<?php

declare(strict_types=1);

namespace Infocyph\ArrayKit\Tests\Feature;

use Infocyph\ArrayKit\DTO\DTO;
use Infocyph\ArrayKit\Tests\Fixtures\DTOTraitUser;
use Infocyph\ArrayKit\Tests\Fixtures\TestPersonDto;
use Infocyph\ArrayKit\Tests\Fixtures\TestVisibilityDto;
use InvalidArgumentException;

it('can create a DTO from an array', function () {
    $dto = TestPersonDto::create(['name' => 'Alice', 'age' => 30, 'extra' => 'ignored']);

    // Cast to array using ->toArray()
    $data = $dto->toArray();
    expect($data)->toBe([
        'name' => 'Alice',
        'age' => 30,
    ])->and($dto->name)->toBe('Alice')
        ->and($dto->age)->toBe(30);
});

it('can hydrate an existing DTO instance from an array', function () {
    $dto = new TestPersonDto();

    $dto->fromArray(['name' => 'Bob', 'age' => 28, 'ignored' => true]);

    expect($dto->toArray())->toBe([
        'name' => 'Bob',
        'age' => 28,
    ]);
});

it('supports hydrate mapping and scalar coercion', function () {
    $dto = new TestPersonDto();

    $dto->hydrate(['full_name' => 'Carol', 'age' => '33'], ['full_name' => 'name'], true);

    expect($dto->toArray())->toBe([
        'name' => 'Carol',
        'age' => 33,
    ]);
});

it('accepts exact native-range integers during strict DTO hydration', function () {
    $dto = new TestPersonDto();
    $dto->hydrateStrict(['years' => (string) PHP_INT_MAX], ['years' => 'age']);
    expect($dto->age)->toBe(PHP_INT_MAX);

    $dto->hydrateStrict(['age' => (string) PHP_INT_MIN]);
    expect($dto->age)->toBe(PHP_INT_MIN);
});

it('rejects lossy integer inputs while preserving the existing coercion contract', function (mixed $input) {
    $dto = new TestPersonDto();
    $dto->hydrate(['age' => '3.9'], coerce: true);

    expect(fn() => $dto->hydrateStrict(['age' => $input]))
        ->toThrow(InvalidArgumentException::class, 'in-range decimal integer')
        ->and($dto->age)->toBe(3);
})->with(['3.9', '2e2', (string) PHP_INT_MAX . '0', 3.0, INF, NAN, null]);

it('rejects unknown, hooked and restricted fields through strict hydration', function () {
    $dto = new class extends DTO {
        public int $hookCalls = 0;

        public ?int $nullable = 1;

        public private(set) int $restricted = 1;

        public string|int|null $union = null;

        public int $number = 0 {
            set {
                $this->hookCalls++;
                $this->number = $value;
            }
        }
    };

    expect(fn() => $dto->hydrateStrict(['unknown' => 1]))->toThrow(InvalidArgumentException::class)
        ->and(fn() => $dto->hydrateStrict(['number' => '2']))->toThrow(InvalidArgumentException::class)
        ->and(fn() => $dto->hydrateStrict(['restricted' => 2]))->toThrow(InvalidArgumentException::class)
        ->and($dto->restricted)->toBe(1)
        ->and($dto->hydrateStrict(['nullable' => null])->nullable)->toBeNull()
        ->and($dto->hydrateStrict(['union' => '2'])->union)->toBe('2')
        ->and($dto->hookCalls)->toBe(0);
});

it('supports nested DTO hydration and deep export', function () {
    $dto = new DTOTraitUser();
    $dto->hydrateNested(['address' => ['city' => 'Paris']]);

    expect($dto->toArrayDeep())->toBe([
        'address' => ['city' => 'Paris'],
    ]);
});

it('hydrates and exports only public instance properties', function () {
    $dto = new TestVisibilityDto();

    $dto->hydrate([
        'shared' => 'changed',
        'nickname' => null,
        'protectedValue' => 'changed',
        'privateValue' => 'changed',
    ], coerce: true);

    expect($dto->toArray())->toBe(['nickname' => null])
        ->and($dto->nickname)->toBeNull()
        ->and($dto::$shared)->toBe('original')
        ->and($dto->nonPublicValues())->toBe(['protected', 'private']);
});
