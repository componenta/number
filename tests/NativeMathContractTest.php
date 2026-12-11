<?php

declare(strict_types=1);

use Componenta\Number\Exception\InvalidNumberException;
use Componenta\Number\Exception\NumberDivisionByZeroException;
use Componenta\Number\Exception\NumberOverflowException;
use Componenta\Number\IntegerMath;
use Componenta\Number\NativeMath;
use Componenta\Number\NativeResultMode;
use Componenta\Number\Number;
use Componenta\Number\NumericAggregate;

it('retains the checked numeric contract and explicit finite integer promotion', function (): void {
    $mode = NativeResultMode::PreferInteger;
    expect(fn () => NativeMath::add(PHP_INT_MAX, 1))->toThrow(NumberOverflowException::class)
        ->and(fn () => (new Number(PHP_INT_MAX))->add(1))->toThrow(NumberOverflowException::class)
        ->and(NativeMath::add(PHP_INT_MAX, 1, $mode))->toBe(-(float) PHP_INT_MIN)
        ->and(NativeMath::subtract(PHP_INT_MIN, 1, $mode))->toBe((float) PHP_INT_MIN - 1.0)
        ->and(NativeMath::multiply(PHP_INT_MAX, 2, $mode))->toBe((float) PHP_INT_MAX * 2.0)
        ->and(NativeMath::divide(PHP_INT_MIN, -1, $mode))->toBe(-(float) PHP_INT_MIN)
        ->and(NativeMath::divide(6, 2))->toBe(3.0)
        ->and(NativeMath::divide(6, 2, $mode))->toBe(3)
        ->and(NativeMath::divide(3, 2, $mode))->toBe(1.5)
        ->and(NativeMath::add(1.0, 1.0, $mode))->toBe(2.0)
        ->and(NativeMath::remainder(-5, 2.0, $mode))->toBe(-1)
        ->and(fn () => NativeMath::divide(1, 0, $mode))->toThrow(NumberDivisionByZeroException::class)
        ->and(fn () => NativeMath::add(NAN, 1, $mode))->toThrow(InvalidNumberException::class)
        ->and(fn () => NativeMath::multiply(PHP_FLOAT_MAX, 2, $mode))->toThrow(NumberOverflowException::class);
});

it('does not round an odd large integer before arithmetic with another native value', function (): void {
    if (PHP_INT_SIZE !== 8) {
        test()->markTestSkipped('An odd integer beyond binary64 precision requires 64-bit PHP.');
    }

    $n = 9007199254740993;
    $mode = NativeResultMode::PreferInteger;
    expect(NativeMath::add($n, 0.0, $mode))->toBe($n)
        ->and(NativeMath::multiply($n, 1.0, $mode))->toBe($n)
        ->and(NativeMath::divide($n, 1.0, $mode))->toBe($n)
        ->and(NativeMath::add($n, 0.5, $mode))->toBe(9007199254740994.0)
        ->and(NativeMath::multiply($n, 1.5, $mode))->toBe(13510798882111490.0)
        ->and(NativeMath::divide($n, 1.5, $mode))->toBe(6004799503160662.0)
        ->and(NativeMath::remainder($n, 2.5, $mode))->toBe(0.5);
});

it('rounds an exact product quotient only after removing the intermediate scale', function (): void {
    $mode = NativeResultMode::PreferInteger;
    expect(NativeMath::multiplyDivide(PHP_INT_MAX, 8, 8, $mode))->toBe(PHP_INT_MAX)
        ->and(NativeMath::multiplyDivide(PHP_INT_MIN, 8, 8, $mode))->toBe(PHP_INT_MIN)
        ->and(NativeMath::multiplyDivide(PHP_INT_MAX, 8, -8, $mode))->toBe(-PHP_INT_MAX)
        ->and(NativeMath::multiplyDivide(3, 5, 2, $mode))->toBe(7.5)
        ->and(NativeMath::multiplyDivide(PHP_FLOAT_MAX, 8.0, 8.0, $mode))->toBe(PHP_FLOAT_MAX)
        ->and(NativeMath::multiplyDivide(PHP_FLOAT_MAX, 8.0, -8.0))->toBe(-PHP_FLOAT_MAX)
        ->and(NativeMath::multiplyDivide(0, 8, 8, $mode))->toBe(0)
        ->and(fn () => NativeMath::multiplyDivide(0, 2, 0, $mode))->toThrow(NumberDivisionByZeroException::class);
});

it('retains exact integral means and signed sums in promoting aggregation', function (): void {
    $mode = NativeResultMode::PreferInteger;
    $max = PHP_INT_MAX;
    $min = PHP_INT_MIN;
    expect(NumericAggregate::average([$max, $max], $mode))->toBe($max)
        ->and(NumericAggregate::average([$max, $max - 2], $mode))->toBe($max - 1)
        ->and(NumericAggregate::average([$min, $min], $mode))->toBe($min)
        ->and(NumericAggregate::average([$max, 1, -$max, 0], $mode))->toBe(0.25)
        ->and(NumericAggregate::average([2.0, 4], $mode))->toBe(3)
        ->and(NumericAggregate::average([2, 4]))->toBe(3.0)
        ->and(NumericAggregate::sum([$max, 1, -$max], $mode))->toBe(1)
        ->and(NumericAggregate::sum([$max, 1.0, -$max], $mode))->toBe(1)
        ->and(NumericAggregate::sum([$max, 1], $mode))->toBe(-(float) PHP_INT_MIN)
        ->and(NumericAggregate::sum([PHP_FLOAT_MAX, PHP_FLOAT_MAX, -PHP_FLOAT_MAX], $mode))->toBe(PHP_FLOAT_MAX)
        ->and(NumericAggregate::average([PHP_FLOAT_MAX, PHP_FLOAT_MAX, -PHP_FLOAT_MAX, -PHP_FLOAT_MAX], $mode))->toBe(0.0)
        ->and(fn () => NumericAggregate::sum([$max, 1]))->toThrow(NumberOverflowException::class);
});

it('rounds integers before promotion rather than rounding an already converted float', function (): void {
    $mode = NativeResultMode::PreferInteger;
    expect(NativeMath::round(PHP_INT_MAX, 2, mode: $mode))->toBe(PHP_INT_MAX)
        ->and(NativeMath::round(-15, -1, mode: $mode))->toBe(-20)
        ->and(NativeMath::round(PHP_INT_MAX, -1, mode: $mode))->toBe(PHP_INT_SIZE === 8 ? 9223372036854775810.0 : 2147483650.0)
        ->and(fn () => NativeMath::round(PHP_INT_MAX, -1))->toThrow(NumberOverflowException::class);
});

it('retains the strict value type and failure contract for explicit and omitted result modes', function (): void {
    // All values are literal references, not results from another implementation.
    foreach ([null, NativeResultMode::Checked] as $mode) {
        expect(IntegerMath::add(4, 5, $mode))->toBe(9)
            ->and(IntegerMath::subtract(4, 5, $mode))->toBe(-1)
            ->and(IntegerMath::multiply(-4, 5, $mode))->toBe(-20)
            ->and(IntegerMath::divide(-9, 2, $mode))->toBe(-4)
            ->and(IntegerMath::round(15, -1, resultMode: $mode))->toBe(20)
            ->and(fn () => IntegerMath::add(PHP_INT_MAX, 1, $mode))->toThrow(NumberOverflowException::class)
            ->and(fn () => IntegerMath::subtract(PHP_INT_MIN, 1, $mode))->toThrow(NumberOverflowException::class)
            ->and(fn () => IntegerMath::multiply(PHP_INT_MIN, -1, $mode))->toThrow(NumberOverflowException::class)
            ->and(fn () => IntegerMath::divide(PHP_INT_MIN, -1, $mode))->toThrow(NumberOverflowException::class)
            ->and(fn () => IntegerMath::round(PHP_INT_MAX, -1, resultMode: $mode))->toThrow(NumberOverflowException::class)
            ->and(fn () => IntegerMath::divide(1, 0, $mode))->toThrow(NumberDivisionByZeroException::class)
            ->and(NativeMath::add(4, 5.0, $mode))->toBe(9.0)
            ->and(NativeMath::subtract(4, 5.0, $mode))->toBe(-1.0)
            ->and(NativeMath::multiply(4, 5.0, $mode))->toBe(20.0)
            ->and(NativeMath::divide(6, 2, $mode))->toBe(3.0)
            ->and(NativeMath::remainder(5, 2.0, $mode))->toBe(1.0)
            ->and(NativeMath::multiplyDivide(PHP_INT_MAX, 8, 8, $mode))->toBe((float) PHP_INT_MAX)
            ->and(NativeMath::round(15, -1, mode: $mode))->toBe(20)
            ->and(fn () => NativeMath::add(PHP_INT_MAX, 1, $mode))->toThrow(NumberOverflowException::class)
            ->and(NumericAggregate::sum([1, 2.0], $mode))->toBe(3.0)
            ->and(NumericAggregate::sum([1, 2], $mode))->toBe(3)
            ->and(NumericAggregate::average([2, 4], $mode))->toBe(3.0)
            ->and(fn () => NumericAggregate::sum([PHP_INT_MAX, 1], $mode))->toThrow(NumberOverflowException::class);
    }
});
