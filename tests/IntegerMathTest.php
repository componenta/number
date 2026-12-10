<?php
declare(strict_types=1);

use Componenta\Number\IntegerMath as M;
use Componenta\Number\Exception\NumberOverflowException;
use Componenta\Number\Exception\NumberDivisionByZeroException;
use Componenta\Number\Exception\NumberDomainException;

it('throws on integer overflow instead of returning floats', function (): void {
    foreach ([
        fn () => M::checkedAdd(PHP_INT_MAX,1),
        fn () => M::checkedAdd(PHP_INT_MIN,-1),
        fn () => M::checkedSubtract(PHP_INT_MIN,1),
        fn () => M::checkedSubtract(PHP_INT_MAX,-1),
        fn () => M::checkedMultiply(PHP_INT_MAX,2),
        fn () => M::checkedMultiply(PHP_INT_MIN,-1),
        fn () => M::negate(PHP_INT_MIN),
        fn () => M::divide(PHP_INT_MIN,-1),
        fn () => M::checkedPower(2,PHP_INT_SIZE*8-1),
        fn () => M::gcd(PHP_INT_MIN,0),
        fn () => M::lcm(PHP_INT_MIN,1),
        fn () => M::factorial(1000000),
        fn () => M::fibonacci(1000000),
    ] as $operation) {
        expect($operation)->toThrow(NumberOverflowException::class);
    }
    expect(M::checkedPower(-2,PHP_INT_SIZE*8-1))->toBe(PHP_INT_MIN);
});

it('saturates in the mathematically correct direction', function (): void {
    expect(M::saturatingAdd(PHP_INT_MAX,1))->toBe(PHP_INT_MAX)
        ->and(M::saturatingAdd(PHP_INT_MIN,-1))->toBe(PHP_INT_MIN)
        ->and(M::saturatingSubtract(PHP_INT_MIN,1))->toBe(PHP_INT_MIN)
        ->and(M::saturatingSubtract(PHP_INT_MAX,-1))->toBe(PHP_INT_MAX)
        ->and(M::saturatingMultiply(PHP_INT_MIN,-1))->toBe(PHP_INT_MAX)
        ->and(M::saturatingMultiply(PHP_INT_MAX,-2))->toBe(PHP_INT_MIN)
        ->and(M::saturatingMultiply(-2,-3))->toBe(6);
});

it('implements signed division and non-negative Euclidean residues', function (int $a,int $b,int $floor,int $ceil,int $residue,int $remainder): void {
    expect(M::floorDiv($a,$b))->toBe($floor)
        ->and(M::ceilDiv($a,$b))->toBe($ceil)
        ->and(M::modulo($a,$b))->toBe($residue)
        ->and(M::remainder($a,$b))->toBe($remainder);
})->with([
    // Remainders use the exact quotient truncated toward zero, not the
    // implementation's native remainder expression.
    [7,3,2,3,1,1],
    [-7,3,-3,-2,2,-1],
    [7,-3,-3,-2,1,1],
    [-7,-3,2,3,2,-1],
    [-6,3,-2,-2,0,0],
    [1,PHP_INT_MIN,-1,0,1,1],
    [-1,PHP_INT_MIN,0,1,PHP_INT_MAX,-1],
]);

it('handles integer limits and mathematical identities', function (): void {
    expect(M::gcd(PHP_INT_MIN,2))->toBe(2)
        ->and(M::gcd(-54,24))->toBe(6)
        ->and(M::gcd(0,0))->toBe(0)
        ->and(M::lcm(-12,18))->toBe(36)
        ->and(M::lcm(0,PHP_INT_MIN))->toBe(0)
        ->and(M::factorial(0))->toBe(1)
        ->and(M::factorial(10))->toBe(3628800)
        ->and(M::fibonacci(0))->toBe(0)
        ->and(M::fibonacci(10))->toBe(55)
        ->and(M::checkedPower(0,0))->toBe(1)
        ->and(M::checkedPower(-1,PHP_INT_MAX))->toBe(-1)
        ->and(M::remainder(PHP_INT_MIN,-1))->toBe(0)
        ->and(fn () => M::divide(1,0))->toThrow(NumberDivisionByZeroException::class)
        ->and(fn () => M::modulo(1,0))->toThrow(NumberDivisionByZeroException::class)
        ->and(fn () => M::checkedPower(2,-1))->toThrow(NumberDomainException::class);
});

it('rounds integer magnitudes without converting to float', function (int $value, RoundingMode $mode, int $expected): void {
    expect(M::round($value,-1,$mode))->toBe($expected);
})->with([
    [15,RoundingMode::HalfAwayFromZero,20], [-15,RoundingMode::HalfAwayFromZero,-20],
    [15,RoundingMode::HalfTowardsZero,10], [-15,RoundingMode::HalfTowardsZero,-10],
    [15,RoundingMode::HalfEven,20], [25,RoundingMode::HalfEven,20],
    [15,RoundingMode::HalfOdd,10], [25,RoundingMode::HalfOdd,30],
    [-19,RoundingMode::TowardsZero,-10], [-11,RoundingMode::AwayFromZero,-20],
    [-11,RoundingMode::NegativeInfinity,-20], [-11,RoundingMode::PositiveInfinity,-10],
    [11,RoundingMode::NegativeInfinity,10], [11,RoundingMode::PositiveInfinity,20],
    [14,RoundingMode::HalfAwayFromZero,10], [16,RoundingMode::HalfTowardsZero,20],
]);

it('handles huge precisions and overflow in integer rounding', function (): void {
    expect(M::round(PHP_INT_MAX,0))->toBe(PHP_INT_MAX)
        ->and(M::round(PHP_INT_MIN,1))->toBe(PHP_INT_MIN)
        ->and(M::round(50,-2,RoundingMode::HalfEven))->toBe(0)
        ->and(M::round(-50,-2,RoundingMode::HalfOdd))->toBe(-100)
        ->and(M::round(42,PHP_INT_MIN))->toBe(0)
        ->and(fn () => M::round(42,PHP_INT_MIN,RoundingMode::AwayFromZero))->toThrow(NumberOverflowException::class)
        ->and(fn () => M::round(PHP_INT_MAX,-1,RoundingMode::PositiveInfinity))->toThrow(NumberOverflowException::class)
        ->and(fn () => M::round(PHP_INT_MIN,-1,RoundingMode::NegativeInfinity))->toThrow(NumberOverflowException::class);
});

it('rounds to a representable power of ten larger than the operand', function (): void {
    $places = strlen((string) PHP_INT_MAX) - 1;
    $step = (int) ('1' . str_repeat('0', $places));
    expect(M::round(42,-5,RoundingMode::AwayFromZero))->toBe(100000)
        ->and(M::round(-42,-5,RoundingMode::AwayFromZero))->toBe(-100000)
        ->and(M::round(42,-5,RoundingMode::PositiveInfinity))->toBe(100000)
        ->and(M::round(-42,-5,RoundingMode::NegativeInfinity))->toBe(-100000)
        ->and(M::round(42,-5,RoundingMode::NegativeInfinity))->toBe(0)
        ->and(M::round(-42,-5,RoundingMode::PositiveInfinity))->toBe(0)
        ->and(M::round(1,-$places,RoundingMode::AwayFromZero))->toBe($step)
        ->and(M::round(-1,-$places,RoundingMode::AwayFromZero))->toBe(-$step)
        ->and(M::round(1,-$places-1,RoundingMode::HalfEven))->toBe(0)
        ->and(M::round(0,PHP_INT_MIN,RoundingMode::AwayFromZero))->toBe(0)
        ->and(fn () => M::round(1,-$places-1,RoundingMode::AwayFromZero))->toThrow(NumberOverflowException::class);
});

it('keeps exact native integer values when the default rounding precision is omitted', function (): void {
    foreach ([15, -15, 123, -123, PHP_INT_MAX, PHP_INT_MIN] as $value) {
        expect(\Componenta\Number\IntegerMath::round($value))->toBe($value);
    }
});
