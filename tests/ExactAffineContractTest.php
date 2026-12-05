<?php

declare(strict_types=1);

use Componenta\Number\FloatMath as F;

it('rounds the exact affine expression once even outside the old recovery region', function (string $method, array $args, string $expected): void {
    // Expected bits computed independently with Python Fraction from the
    // represented binary64 inputs, then rounded once to binary64.
    expect(bin2hex(pack('E', F::$method(...$args))))->toBe($expected);
})->with([
    ['lerp', [-1.0, 2.0, 0.3333341], '3ec34b365f3a0000'],
    ['lerp', [-1.0, 2.0, 0.333332], 'bed0c6f7a0b50000'],
    ['lerp', [-3.0, 7.0, 0.30001], '3f1a36e2eb1c4000'],
    ['lerp', [-3.0, 7.0, 0.29999], 'bf1a36e2eb1c8000'],
    ['lerp', [-1.0, 1.0, 0.10000000000000002], 'bfe9999999999999'],
    ['lerp', [1.23456789012345, 9.87654321098765, 0.345678901234567], '4010e33e0f162152'],
    ['lerp', [9.87654321098765, 1.23456789012345, 0.654321098765433], '4010e33e0f162152'],
    ['lerp', [1e308, 1.0, 0.9], '7fac7b1f3cac7431'],
    ['lerp', [-1e308, -1.0, 0.9], 'ffac7b1f3cac7431'],
    ['lerp', [-1e308, 1e308, 0.25], 'ffd1ccf385ebc8a0'],
    ['lerp', [1.0, 1.0000000000000002, 0.5], '3ff0000000000000'],
    ['lerp', [1.0000000000000002, 1.0000000000000004, 0.5], '3ff0000000000002'],
    ['lerp', [2.2250738585072014e-308, 2.225073858507202e-308, 0.5], '0010000000000000'],
    ['lerp', [-5e-324, 5e-324, 0.25], '8000000000000000'],
    ['map', [0.3333341, 0.0, 1.0, -1.0, 2.0], '3ec34b365f3a0000'],
    ['map', [0.30001, 0.0, 1.0, -3.0, 7.0], '3f1a36e2eb1c4000'],
    ['map', [1.23456789, -0.987654321, 2.3456789, -9.87654321, 7.654321], '3ffcf8a07dcb041d'],
    ['map', [0.1111111111111111, -1.0, 1.0, -10.0, 10.0], '3ff1c71c71c71c72'],
    ['map', [0.1111111111111111, -1.0, 1.0, 10.0, -10.0], 'bff1c71c71c71c72'],
    ['map', [0.25, 0.0, 1.0, 10.0, 20.0], '4029000000000000'],
    ['map', [0.1, 0.0, 0.3, 0.0, 0.7], '3fcdddddddddddde'],
    ['map', [1.0, -1e308, 1e308, 0.0, 1.0], '3fe0000000000000'],
    ['map', [2.0 ** -200, 0.0, 2.0 ** 900, 0.0, 2.0 ** 800], '2d30000000000000'],
    ['map', [1.0000000000000002, 1.0, 2.0, 1.0, 1.5], '3ff0000000000000'],
    ['map', [1.0000000000000002, 1.0, 2.0, 1.5, 1.0], '3ff8000000000000'],
    ['map', [5e-324, 0.0, 2.0 ** -50, 0.0, 2.0 ** 1000], '3e70000000000000'],
    ['map', [1.0, -1e300, 1e299, -1e300, 1e299], '3ff0000000000000'],
]);

it('retains signed zero selections on endpoints and constant maps', function (): void {
    expect(pack('E', F::lerp(-0.0, 0.0, 0.5)))->toBe(pack('E', -0.0))
        ->and(bin2hex(pack('E', F::map(4.0, 4.0, 9.0, -0.0, 2.0))))->toBe('8000000000000000')
        ->and(bin2hex(pack('E', F::map(9.0, 4.0, 9.0, 2.0, -0.0))))->toBe('8000000000000000')
        ->and(pack('E', F::map(0.25, 0.0, 1.0, -0.0, 0.0)))->toBe(pack('E', -0.0))
        ->and(pack('E', F::map(0.75, 0.0, 1.0, -0.0, 0.0)))->toBe(pack('E', 0.0))
        ->and(pack('E', F::map(-0.0, -1.0, 1.0, -1.0, 1.0)))->toBe(pack('E', -0.0));
});

it('selects the nearest signed-zero target by exact distance even when the rounded distances tie', function (
    float $value, float $minimum, float $maximum, float $left, float $right, string $expected
): void {
    expect(bin2hex(pack('E', F::map($value, $minimum, $maximum, $left, $right))))->toBe($expected);
})->with([
    [5e-324, -PHP_FLOAT_MAX, PHP_FLOAT_MAX, -0.0, 0.0, '0000000000000000'],
    [-5e-324, -PHP_FLOAT_MAX, PHP_FLOAT_MAX, -0.0, 0.0, '8000000000000000'],
    [0.0, -PHP_FLOAT_MAX, PHP_FLOAT_MAX, -0.0, 0.0, '8000000000000000'],
    [5e-324, -PHP_FLOAT_MAX, PHP_FLOAT_MAX, 0.0, -0.0, '8000000000000000'],
    [-5e-324, -PHP_FLOAT_MAX, PHP_FLOAT_MAX, 0.0, -0.0, '0000000000000000'],
    [0.0, -PHP_FLOAT_MAX, PHP_FLOAT_MAX, 0.0, -0.0, '0000000000000000'],
    [2.0, 1.0, 3.0, -0.0, 0.0, '8000000000000000'],
    [2.0 + 2.0 ** -51, 1.0, 3.0, -0.0, 0.0, '0000000000000000'],
    [2.0 - 2.0 ** -52, 1.0, 3.0, -0.0, 0.0, '8000000000000000'],
    [1.0, 1.0, 3.0, -0.0, 0.0, '8000000000000000'],
    [3.0, 1.0, 3.0, -0.0, 0.0, '0000000000000000'],
]);

it('selects the correct signed zero around a nonzero exact midpoint despite tied rounded distances', function (): void {
    // For [-A, A+2M] the exact midpoint is M; for [-A-2M, A]
    // it is -M. The nearby represented values have the same rounded
    // endpoint distances, so the exact comparison must distinguish them.
    $a = 2.0 ** 1000;
    $m = 2.0 ** 948;
    $u = 2.0 ** 896;
    foreach ([
        [-$a, $a + 2 * $m, $m - $u, '8000000000000000'],
        [-$a, $a + 2 * $m, $m, '8000000000000000'],
        [-$a, $a + 2 * $m, $m + $u, '0000000000000000'],
        [-$a - 2 * $m, $a, -$m - $u, '8000000000000000'],
        [-$a - 2 * $m, $a, -$m, '8000000000000000'],
        [-$a - 2 * $m, $a, -$m + $u, '0000000000000000'],
    ] as [$minimum, $maximum, $value, $expected]) {
        expect(bin2hex(pack('E', F::map($value, $minimum, $maximum, -0.0, 0.0))))->toBe($expected);
    }
});
