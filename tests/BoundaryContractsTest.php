<?php

declare(strict_types=1);

use Componenta\Number\FloatMath as F;
use Componenta\Number\IntegerMath as I;
use Componenta\Number\NumberParser as P;
use Componenta\Number\NumericRange as R;
use Componenta\Number\NumericSequence as S;
use Componenta\Number\Percentage;
use Componenta\Number\Exception\InvalidNumberException;
use Componenta\Number\Exception\NumberDivisionByZeroException;
use Componenta\Number\Exception\NumberOverflowException;

it('rejects non-finite operands independently of their position or an otherwise trivial result', function (float $invalid): void {
    // Every call below must reject invalid input, even when a different
    // operand could otherwise select an endpoint or annihilate the result.
    foreach ([
        fn () => F::add($invalid,0.0), fn () => F::add(0.0,$invalid),
        fn () => F::subtract($invalid,0.0), fn () => F::subtract(0.0,$invalid),
        fn () => F::multiply($invalid,0.0), fn () => F::multiply(0.0,$invalid),
        fn () => F::divide($invalid,1.0), fn () => F::divide(0.0,$invalid),
        fn () => F::remainder($invalid,1.0), fn () => F::remainder(0.0,$invalid),
        fn () => F::sqrt($invalid), fn () => F::cbrt($invalid),
        fn () => F::power($invalid,0), fn () => F::power(1.0,$invalid),
        fn () => F::round($invalid,PHP_INT_MAX),
        fn () => F::lerp($invalid,1.0,1.0),
        fn () => F::lerp(1.0,$invalid,0.0),
        fn () => F::lerp(1.0,1.0,$invalid),
        fn () => F::map($invalid,0.0,1.0,0.0,1.0),
        fn () => F::map(0.5,$invalid,1.0,0.0,1.0),
        fn () => F::map(0.5,0.0,$invalid,0.0,1.0),
        fn () => F::map(1.0,0.0,1.0,$invalid,1.0),
        fn () => F::map(0.0,0.0,1.0,0.0,$invalid),
        fn () => F::isApproximatelyEqual($invalid,1.0),
        fn () => F::isApproximatelyEqual(1.0,$invalid),
        fn () => F::isApproximatelyEqual(1.0,1.0,$invalid,0.0),
        fn () => F::isApproximatelyEqual(1.0,1.0,0.0,$invalid),
        fn () => F::distance2D($invalid,0,0,0),
        fn () => F::distance2D(0,$invalid,0,0),
        fn () => F::distance2D(0,0,$invalid,0),
        fn () => F::distance2D(0,0,0,$invalid),
        fn () => F::distance3D(0,0,$invalid,0,0,0),
        fn () => F::distance3D(0,0,0,0,0,$invalid),
        fn () => Percentage::of($invalid,0.0),
        fn () => Percentage::of(0.0,$invalid),
        fn () => Percentage::ratio($invalid,1.0),
        fn () => Percentage::ratio(0.0,$invalid),
    ] as $operation) {
        expect($operation)->toThrow(InvalidNumberException::class);
    }
})->with([[NAN],[INF],[-INF]]);

it('distinguishes arithmetic overflow from zero divisors and preserves exact signed-zero cases', function (): void {
    expect(fn () => F::divide(1.0,-0.0))->toThrow(NumberDivisionByZeroException::class)
        ->and(fn () => F::remainder(1.0,-0.0))->toThrow(NumberDivisionByZeroException::class)
        ->and(fn () => Percentage::ratio(1.0,-0.0))->toThrow(NumberDivisionByZeroException::class)
        ->and(fn () => F::add(PHP_FLOAT_MAX,PHP_FLOAT_MAX))->toThrow(NumberOverflowException::class)
        ->and(fn () => F::divide(PHP_FLOAT_MAX,0.5))->toThrow(NumberOverflowException::class)
        ->and(fn () => Percentage::of(PHP_FLOAT_MAX,200.0))->toThrow(NumberOverflowException::class)
        ->and(fn () => Percentage::ratio(PHP_FLOAT_MAX,0.5))->toThrow(NumberOverflowException::class)
        ->and(pack('E',F::round(-0.0,PHP_INT_MIN)))->toBe(pack('E',-0.0))
        ->and(pack('E',F::sqrt(-0.0)))->toBe(pack('E',-0.0))
        ->and(pack('E',F::cbrt(-0.0)))->toBe(pack('E',-0.0))
        ->and(pack('E',F::remainder(-4.0,2.0)))->toBe(pack('E',-0.0))
        ->and(pack('E',Percentage::of(-0.0,100.0)))->toBe(pack('E',-0.0))
        ->and(pack('E',Percentage::ratio(-0.0,2.0)))->toBe(pack('E',-0.0));
});

it('checks exact factorial and Fibonacci limits without relying on overflowing native arithmetic', function (): void {
    $factorialIndex = PHP_INT_SIZE === 8 ? 20 : 12;
    $fibonacciIndex = PHP_INT_SIZE === 8 ? 92 : 46;
    $factorial = PHP_INT_SIZE === 8 ? '2432902008176640000' : '479001600';
    $fibonacci = PHP_INT_SIZE === 8 ? '7540113804746346429' : '1836311903';
    expect(I::factorial(1))->toBe(1)
        ->and(I::fibonacci(1))->toBe(1)
        ->and(I::fibonacci(2))->toBe(1)
        ->and(I::factorial($factorialIndex))->toBe((int)$factorial)
        ->and(I::fibonacci($fibonacciIndex))->toBe((int)$fibonacci)
        ->and(fn () => I::factorial($factorialIndex+1))->toThrow(NumberOverflowException::class)
        ->and(fn () => I::fibonacci($fibonacciIndex+1))->toThrow(NumberOverflowException::class)
        ->and(I::gcd(0,-42))->toBe(42)
        ->and(I::gcd(-42,0))->toBe(42)
        ->and(I::lcm(-21,-6))->toBe(42)
        ->and(I::lcm(7,0))->toBe(0)
        ->and(I::checkedPower(0,1))->toBe(0)
        ->and(I::checkedPower(-3,3))->toBe(-27);
});

it('never converts mixed native range bounds through an imprecise float', function (): void {
    if (PHP_INT_SIZE !== 8) {
        test()->skip('Requires 64-bit native integers.');
    }
    $range = new R(9007199254740993,9007199254740994.0);
    expect($range->contains(9007199254740992.0))->toBeFalse()
        ->and($range->contains(9007199254740993))->toBeTrue()
        ->and($range->contains(9007199254740994.0))->toBeTrue()
        ->and($range->clamp(9007199254740992.0))->toBe(9007199254740993)
        ->and($range->clamp(9007199254740995))->toBe(9007199254740994.0)
        ->and(P::parseInt('1e18'))->toBe(1000000000000000000);
});

it('handles the largest native step and the default floating step lazily', function (): void {
    expect(iterator_to_array(S::integers(0,PHP_INT_MIN,PHP_INT_MIN)))->toBe([0,PHP_INT_MIN])
        ->and(iterator_to_array(S::integers(PHP_INT_MAX,PHP_INT_MIN,PHP_INT_MIN)))->toBe([PHP_INT_MAX,-1])
        ->and(iterator_to_array(S::floats(0.0,2.0)))->toBe([0.0,1.0,2.0])
        ->and(iterator_to_array(S::integers(PHP_INT_MAX,PHP_INT_MAX)))->toBe([PHP_INT_MAX]);
});

it('rejects every invalid three dimensional coordinate before cancellation or overflow can hide it', function (float $invalid): void {
    // All six coordinates are independently observable input obligations.
    // Other coordinates deliberately produce an overflowing difference.
    $coordinates = [-PHP_FLOAT_MAX, -PHP_FLOAT_MAX, -PHP_FLOAT_MAX, PHP_FLOAT_MAX, PHP_FLOAT_MAX, PHP_FLOAT_MAX];
    foreach (array_keys($coordinates) as $position) {
        $arguments = $coordinates;
        $arguments[$position] = $invalid;
        expect(fn () => F::distance3D(...$arguments))->toThrow(InvalidNumberException::class);
    }
})->with([[NAN], [INF], [-INF]]);
