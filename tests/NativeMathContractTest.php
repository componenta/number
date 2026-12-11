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

it('scales original native values by exact decimal powers without intermediate overflow', function (): void {
    $mode = NativeResultMode::PreferInteger;
    $bits = static fn (int|float $value): string => bin2hex(pack('E', $value));

    expect(NativeMath::scaleByPowerOfTen(12, 3))->toBe(12000)
        ->and(NativeMath::scaleByPowerOfTen(12000, -3))->toBe(12.0)
        ->and(NativeMath::scaleByPowerOfTen(12000, -3, $mode))->toBe(12)
        ->and(NativeMath::scaleByPowerOfTen(12.0, 3, $mode))->toBe(12000.0)
        ->and(NativeMath::scaleByPowerOfTen(PHP_INT_MAX, 0))->toBe(PHP_INT_MAX)
        ->and($bits(NativeMath::scaleByPowerOfTen(9, 24, $mode)))->toBe('451dc74be914d16b')
        ->and($bits(NativeMath::scaleByPowerOfTen(1, -24)))->toBe('3af357c299a88ea7')
        ->and($bits(NativeMath::scaleByPowerOfTen(1e-300, 600)))->toBe('7e37e43c8800759c')
        ->and($bits(NativeMath::scaleByPowerOfTen(1e300, -600)))->toBe('01a56e1fc2f8f359')
        ->and($bits(NativeMath::scaleByPowerOfTen(5e-324, 631)))->toBe('7fd196ddbb256d1d')
        ->and($bits(NativeMath::scaleByPowerOfTen(PHP_FLOAT_MAX, -631)))->toBe('0000000000000004')
        ->and($bits(NativeMath::scaleByPowerOfTen(-1.0, PHP_INT_MIN)))->toBe('8000000000000000')
        ->and($bits(NativeMath::scaleByPowerOfTen(-0.0, PHP_INT_MAX)))->toBe('8000000000000000')
        ->and(fn () => NativeMath::scaleByPowerOfTen(1, 24))->toThrow(NumberOverflowException::class)
        ->and(fn () => NativeMath::scaleByPowerOfTen(5e-324, 632))->toThrow(NumberOverflowException::class)
        ->and(fn () => NativeMath::scaleByPowerOfTen(NAN, 0))->toThrow(InvalidNumberException::class);
});

it('preserves integer-preferred subtraction for either mixed operand position', function (): void {
    $mode = NativeResultMode::PreferInteger;
    expect(NativeMath::subtract(5, 2.0, $mode))->toBe(3)
        ->and(NativeMath::subtract(5.0, 2, $mode))->toBe(3)
        ->and(NativeMath::subtract(5.0, 2.0, $mode))->toBe(3.0)
        ->and(NativeMath::subtract(5, 2.5, $mode))->toBe(2.5)
        ->and(NativeMath::subtract(5.5, 2, $mode))->toBe(3.5);
});

it('rounds a nonintegral quotient of original large native integers before narrowing', function (): void {
    // Python Fraction over the exact integer operands gives the upper
    // adjacent binary64 value; converting the numerator to float first does not.
    $n = (int) '9007199254740993';
    $mode = NativeResultMode::PreferInteger;
    expect(bin2hex(pack('E', NativeMath::divide($n, 6, $mode))))->toBe('4315555555555556')
        ->and(bin2hex(pack('E', NativeMath::divide(-$n, 6, $mode))))->toBe('c315555555555556')
        ->and(NativeMath::divide($n, 3.0, $mode))->toBe(3002399751580331);
})->skip(PHP_INT_SIZE !== 8, 'Requires a native integer beyond binary64 exact integer precision.');

it('preserves the result representation for each position of mixed integral product quotient operands', function (int|float $a, int|float $b, int|float $divisor, int|float $expected): void {
    expect(NativeMath::multiplyDivide($a, $b, $divisor, NativeResultMode::PreferInteger))->toBe($expected)
        ->and(NativeMath::multiplyDivide($a, $b, $divisor))->toBe(9.0)
        ->and(NativeMath::multiplyDivide($a, $b, $divisor, NativeResultMode::Checked))->toBe(9.0);
})->with([
    'all integers' => [6, 3, 2, 9],
    'first float' => [6.0, 3, 2, 9],
    'second float' => [6, 3.0, 2, 9],
    'third float' => [6, 3, 2.0, 9],
    'only first integer' => [6, 3.0, 2.0, 9],
    'only second integer' => [6.0, 3, 2.0, 9],
    'only divisor integer' => [6.0, 3.0, 2, 9],
    'all floats' => [6.0, 3.0, 2.0, 9.0],
]);

it('retains the fractional operand representation even if the exact product quotient is integral', function (): void {
    $mode = NativeResultMode::PreferInteger;
    expect(NativeMath::multiplyDivide(0.5, 6, 1, $mode))->toBe(3.0)
        ->and(NativeMath::multiplyDivide(6, 0.5, 1, $mode))->toBe(3.0)
        ->and(NativeMath::multiplyDivide(2, 3, 0.5, $mode))->toBe(12.0);
});

it('validates every product quotient operand before accepting a finite result or a zero divisor', function (): void {
    foreach ([NAN, INF, -INF] as $invalid) {
        expect(fn () => NativeMath::multiplyDivide($invalid, 2, 0))->toThrow(InvalidNumberException::class)
            ->and(fn () => NativeMath::multiplyDivide(2, $invalid, 0))->toThrow(InvalidNumberException::class)
            ->and(fn () => NativeMath::multiplyDivide(0, 2, $invalid))->toThrow(InvalidNumberException::class);
    }
    foreach ([0, 0.0, -0.0] as $zero) {
        expect(fn () => NativeMath::multiplyDivide(6, 3, $zero))->toThrow(NumberDivisionByZeroException::class)
            ->and(fn () => NativeMath::multiplyDivide(6, 3, $zero, NativeResultMode::PreferInteger))->toThrow(NumberDivisionByZeroException::class);
    }
});

it('retains strict and integer-preferred zero representation under decimal scaling', function (): void {
    $mode = NativeResultMode::PreferInteger;
    expect(NativeMath::scaleByPowerOfTen(0, -1))->toBe(0.0)
        ->and(NativeMath::scaleByPowerOfTen(0, -1, NativeResultMode::Checked))->toBe(0.0)
        ->and(NativeMath::scaleByPowerOfTen(0, -1, $mode))->toBe(0)
        ->and(NativeMath::scaleByPowerOfTen(0, 1))->toBe(0)
        ->and(bin2hex(pack('E', NativeMath::scaleByPowerOfTen(-0.0, -1, $mode))))->toBe('8000000000000000')
        ->and(bin2hex(pack('E', NativeMath::scaleByPowerOfTen(1, -632))))->toBe('0000000000000000')
        ->and(bin2hex(pack('E', NativeMath::scaleByPowerOfTen(-1, -632))))->toBe('8000000000000000');
});

it('scales through both sides of the largest exactly representable decimal power', function (): void {
    // Binary64 expectations computed from exact integer powers and reciprocals.
    $mode = NativeResultMode::PreferInteger;
    foreach ([
        [9, 22, '44b30ee8e7179044'],
        [9, 23, '44e7d2a320dd7455'],
        [9, -22, '3b910022090d2561'],
        [9, -23, '3b5b3369a815089b'],
    ] as [$value, $exponent, $bits]) {
        $result = NativeMath::scaleByPowerOfTen($value, $exponent, $mode);
        expect(is_float($result))->toBeTrue()
            ->and(bin2hex(pack('E', $result)))->toBe($bits);
    }
    expect(fn () => NativeMath::scaleByPowerOfTen(1, strlen((string) PHP_INT_MAX)))->toThrow(NumberOverflowException::class);
});

it('rounds to the nearest whole value when no precision is supplied', function (): void {
    expect(NativeMath::round(2.5))->toBe(3.0)
        ->and(NativeMath::round(-2.5))->toBe(-3.0)
        ->and(NativeMath::round(2.5, rounding: \RoundingMode::HalfEven))->toBe(2.0)
        ->and(NativeMath::round(2))->toBe(2);
});

