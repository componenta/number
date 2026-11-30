<?php

declare(strict_types=1);

use Componenta\Number\FloatMath as F;
use Componenta\Number\Exception\NumberDivisionByZeroException;
use Componenta\Number\Exception\NumberOverflowException;

it('preserves the default rounding precision and mode without relying on native round', function (): void {
    expect(F::round(1.5))->toBe(2.0)
        ->and(F::round(-1.5))->toBe(-2.0)
        ->and(F::round(14.6))->toBe(15.0)
        ->and(F::round(14.6, -1))->toBe(10.0)
        ->and(F::round(1.1e308, -308))->toBe(1e308)
        ->and(F::round(-5.1e307, -308))->toBe(-1e308)
        ->and(pack('E', F::round(5e307, -308, RoundingMode::HalfEven)))->toBe(pack('E', 0.0))
        ->and(F::round(5e307, -308, RoundingMode::HalfAwayFromZero))->toBe(1e308)
        ->and(pack('E', F::round(9.0, PHP_INT_MIN)))->toBe(pack('E', 0.0))
        ->and(pack('E', F::round(-9.0, PHP_INT_MIN)))->toBe(pack('E', -0.0))
        ->and(fn () => F::round(9.0, PHP_INT_MIN, RoundingMode::AwayFromZero))
        ->toThrow(NumberOverflowException::class);
});

it('uses the documented relative tolerance and zero absolute tolerance by default', function (): void {
    // 2^-40 < 10^-12 < 2^-39, by a wide margin relative to
    // the exact represented operands and the larger magnitude scale.
    $close = 1.0 + 2.0 ** -40;
    $far = 1.0 + 2.0 ** -39;
    expect(F::isApproximatelyEqual(1.0, $close))->toBeTrue()
        ->and(F::isApproximatelyEqual($close, 1.0))->toBeTrue()
        ->and(F::isApproximatelyEqual(1.0, $far))->toBeFalse()
        ->and(F::isApproximatelyEqual($far, 1.0))->toBeFalse()
        ->and(F::isApproximatelyEqual(0.0, 1e-14))->toBeFalse()
        ->and(F::isApproximatelyEqual(0.0, 1e-14, 1e-14))->toBeTrue();
});

it('distinguishes both zero signs and the exponent zero convention on the float API', function (): void {
    foreach ([0, 0.0, -0.0] as $exponent) {
        expect(F::power(0.0, $exponent))->toBe(1.0)
            ->and(F::power(-0.0, $exponent))->toBe(1.0);
    }
    foreach ([3, 3.0] as $exponent) {
        expect(pack('E', F::power(0.0, $exponent)))->toBe(pack('E', 0.0))
            ->and(pack('E', F::power(-0.0, $exponent)))->toBe(pack('E', -0.0));
    }
    foreach ([2, 2.0] as $exponent) {
        expect(pack('E', F::power(-0.0, $exponent)))->toBe(pack('E', 0.0));
    }
    expect(fn () => F::power(0.0, -1))->toThrow(NumberDivisionByZeroException::class)
        ->and(fn () => F::power(-0.0, -1.0))->toThrow(NumberDivisionByZeroException::class);
});

it('interpolates and maps in both directions near either endpoint', function (): void {
    expect(F::lerp(2.0, 10.0, 0.25))->toBe(4.0)
        ->and(F::lerp(2.0, 10.0, 0.75))->toBe(8.0)
        ->and(F::lerp(10.0, 2.0, 0.25))->toBe(8.0)
        ->and(F::lerp(10.0, 2.0, 0.75))->toBe(4.0)
        ->and(F::lerp(-10.0, -2.0, 0.75))->toBe(-4.0)
        ->and(F::lerp(-2.0, -10.0, 0.75))->toBe(-8.0)
        ->and(F::map(16.0, 10.0, 18.0, 2.0, 10.0))->toBe(8.0)
        ->and(F::map(16.0, 10.0, 18.0, 10.0, 2.0))->toBe(4.0);
});

it('preserves exact cancellation for fractional endpoints on either side of zero', function (float $a, float $b, float $position, string $expected): void {
    // Independent Python Fraction evaluation of a + (b-a)*position
    // over the represented operands, with one final binary64 rounding.
    expect(bin2hex(pack('E', F::lerp($a, $b, $position))))->toBe($expected)
        ->and(bin2hex(pack('E', F::map($position, 0.0, 1.0, $a, $b))))->toBe($expected);
})->with([
    [-0.125, 0.25, 0.3333333333333333, 'bc60000000000000'],
    [0.25, -0.125, 0.6666666666666666, '3c70000000000000'],
    [-0.5, 0.125, 0.8, '3c80000000000000'],
    [0.125, -0.5, 0.2, 'bc60000000000000'],
]);
