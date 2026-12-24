<?php

declare(strict_types=1);

use Componenta\Number\Exception\InvalidNumberException;
use Componenta\Number\Exception\NumberOverflowException;
use Componenta\Number\Exception\NumberResourceLimitException;
use Componenta\Number\Internal\Binary64Arithmetic;
use Componenta\Number\Internal\DyadicArithmetic as Dyadic;
use Componenta\Number\Internal\NumericValueComparator as Decimal;
use Componenta\Number\Internal\PowerInterval;
use Componenta\Number\Internal\UnsignedDecimal;
use Componenta\Number\NumericAggregate;
use Componenta\Number\NumericSequence;

it('accepts both native endpoints and rejects fractional and out-of-range quotients', function (): void {
    $signBit = PHP_INT_SIZE * 8 - 1;
    $three = [1, '11', 0];
    expect(Dyadic::tryIntegerQuotient(Dyadic::ZERO, $three))->toBe(0)
        ->and(Dyadic::tryIntegerQuotient([1, '11', 0], [1, '11', 1]))->toBeNull()
        ->and(Dyadic::tryIntegerQuotient([1, '1100', 0], [1, '11', 1]))->toBe(2)
        ->and(Dyadic::tryIntegerQuotient([-1, '11', $signBit], $three))->toBe(PHP_INT_MIN)
        ->and(Dyadic::tryIntegerQuotient([1, '11', $signBit], $three))->toBeNull()
        ->and(Dyadic::tryIntegerQuotient([1, decbin(PHP_INT_MAX), 1], [1, '10', 0]))->toBe(PHP_INT_MAX)
        ->and(Dyadic::tryIntegerQuotient([-1, '1' . str_repeat('0', $signBit - 1) . '1', 0], Dyadic::ONE))->toBeNull();
});

it('rounds scaled ratios at the first and last binary64 exponents with both signs', function (): void {
    foreach ([-1, 1] as $sign) {
        foreach ([[1, '1', 0], [1, '11', 0], [1, '1100', -2]] as $denominator) {
            [, $bits, $scale] = $denominator;
            foreach ([1024 => INF, 1023 => 2.0 ** 1023, -1074 => 5e-324, -1075 => 0.0, -1076 => 0.0] as $power => $value) {
                $actual = Dyadic::quotient([$sign, $bits, $scale + $power], $denominator);
                expect(pack('E', $actual))->toBe(pack('E', $sign * $value));
            }
        }

        // A ratio of 5/3 exercises rounding with a nonzero division remainder.
        expect(Dyadic::quotient([$sign, '101', 1024], [1, '11', 0]))->toBe($sign * INF)
            ->and(Dyadic::quotient([$sign, '101', -1075], [1, '11', 0]))->toBe($sign * 5e-324)
            ->and(pack('E', Dyadic::quotient([$sign, '101', -1076], [1, '11', 0])))->toBe(pack('E', $sign * 0.0));
    }
});

it('rounds square and cube roots even when the radicand cannot be represented natively', function (): void {
    foreach ([2, 3] as $degree) {
        foreach ([1024 => INF, 1023 => 2.0 ** 1023, -1074 => 5e-324, -1075 => 0.0, -1076 => 0.0] as $power => $value) {
            $radicand = [1, '11', $degree * $power];
            foreach ([null, 0.0, PHP_FLOAT_MAX] as $hint) {
                expect(Dyadic::roundedRoot($radicand, [1, '11', 0], $degree, $hint))->toBe($value);
            }
        }
    }
});

it('encloses rooted powers on both sides of one with a single significant bit', function (): void {
    // At one bit the neighboring representable bounds are consecutive powers of two.
    foreach ([-5, -3, -1, 0, 1, 3, 5] as $order) {
        foreach ([1, 2, 6] as $roots) {
            $power = ($order * 3) / (2 ** $roots);
            $expected = [[1, '1', (int) floor($power)], [1, '1', (int) ceil($power)]];
            expect(PowerInterval::calculate([1, '1', $order], '11', $roots, 1, 32))->toBe($expected)
                ->and(PowerInterval::calculate([1, '100', $order - 2], '11', $roots, 1, 32))->toBe($expected);
        }
    }
});

it('checks power interval cutoffs before narrowing exponent bits to native integers', function (): void {
    $wide = '1' . str_repeat('0', PHP_INT_SIZE * 8);
    foreach ([-1, 1] as $sign) {
        $base = [1, '1', $sign];
        $inside = [1, '1', $sign * (PHP_INT_MAX - 1)];
        expect(PowerInterval::calculate($base, decbin(PHP_INT_MAX - 1), 0, 1, PHP_INT_MAX))->toBe([$inside, $inside])
            ->and(PowerInterval::calculate($base, decbin(PHP_INT_MAX), 0, 1, PHP_INT_MAX))->toBe($sign)
            ->and(PowerInterval::calculate($base, $wide, 0, 1, PHP_INT_MAX))->toBe($sign)
            ->and(PowerInterval::calculate($base, $wide, PHP_INT_SIZE * 8, 1, 2))->toBe([$base, $base]);
    }
});

it('distinguishes a decisive decimal comparison from a deferred divisibility test', function (): void {
    foreach ([
        ['1e2', '201', false, false],
        ['1e2', '2001', false, false],
        ['1e2', '20', null, true],
        ['1e2', '30', null, false],
        ['-18.00', '6.0', true, true],
        ['19', '6', false, false],
        ['12.1', '3', false, false],
    ] as [$left, $right, $answer, $multiple]) {
        $value = Decimal::normalize($left);
        $divisor = Decimal::normalize($right);
        expect(Decimal::tryMatchWithoutFactors($value, $divisor))->toBe($answer)
            ->and(Decimal::isMultipleOfPrepared($value, Decimal::prepareDivisor($divisor)))->toBe($multiple);
    }
});

it('keeps decimal coefficients and signed orders exact when the exponent crosses zero', function (): void {
    expect(Decimal::normalize(1))->toBe([1, '1', [1, '1'], [0, '0']])
        ->and(Decimal::normalize('-0.0120e+2'))->toBe([-1, '120', [1, '1'], [-1, '2']])
        ->and(Decimal::normalize('-.12e+2'))->toBe([-1, '12', [1, '2'], [0, '0']])
        ->and(Decimal::normalize('1.23e-3'))->toBe([1, '123', [-1, '2'], [-1, '5']])
        ->and(Decimal::normalize('1e-1'))->toBe([1, '1', [0, '0'], [-1, '1']]);
});

it('returns the exact residual when a decimal factor budget ends at a block boundary', function (): void {
    // 10^n has precisely n factors of each kind. Dividing by 2^k leaves 5^k times 10^(n-k).
    $input = '1' . str_repeat('0', 70);
    foreach ([2, 5] as $factor) {
        $residual = $input;
        for ($count = 0; $count <= 70; ++$count) {
            expect(UnsignedDecimal::factorOut($input, $factor, $count))->toBe([$count, $residual]);
            if ($count === 70) {
                break;
            }

            // Divide by a single factor one decimal digit at a time, independently of limb size.
            $carry = 0;
            $quotient = '';
            foreach (str_split($residual) as $digit) {
                $current = $carry * 10 + (int) $digit;
                $quotient .= (string) intdiv($current, $factor);
                $carry = $current % $factor;
            }
            $residual = ltrim($quotient, '0');
        }
        expect(UnsignedDecimal::factorOut($input, $factor))->toBe([70, $residual]);
    }
});

it('checks bounded progression arguments before yielding even a singleton', function (): void {
    foreach ([[NAN, 1, 1, 1], [0, INF, 1, 1], [0, 1, INF, 1], [0, 0, -1, 1], [0, 0, 1, 0]] as $args) {
        expect(fn () => NumericSequence::boundedAscending(...$args)->current())->toThrow(InvalidNumberException::class);
    }
    foreach ([[1, 1.0, 1.0, 1], [1.0, 1, 1.0, 1], [1.0, 1.0, 1, 1]] as $args) {
        expect(iterator_to_array(NumericSequence::boundedAscending(...$args)))->toBe([1]);
    }
    expect(iterator_to_array(NumericSequence::boundedAscending(1.0, 1.0, 1.0, 1)))->toBe([1.0])
        ->and(fn () => NumericSequence::boundedAscending(0, 1, 1, 1)->current())->toThrow(NumberResourceLimitException::class);
});

it('cancels large product exponents before deciding overflow and signed underflow', function (): void {
    $large = array_fill(0, 70, 2.0 ** 1000);
    $small = array_fill(0, 70, 2.0 ** -1000);
    expect(NumericAggregate::product([...$large, ...$small, -3]))->toBe(-3.0)
        ->and(NumericAggregate::product([...$small, ...$large, 3]))->toBe(3.0)
        ->and(fn () => NumericAggregate::product($large))->toThrow(NumberOverflowException::class)
        ->and(pack('E', NumericAggregate::product([...$small, -1])))->toBe(pack('E', -0.0))
        ->and(pack('E', NumericAggregate::product([...$large, -0.0])))->toBe(pack('E', -0.0));
});

it('preserves the default floating result and honors explicit integer preference', function (): void {
    expect(Binary64Arithmetic::multiplyDivide(-6, 8, -4))->toBe(12.0)
        ->and(Binary64Arithmetic::multiplyDivide(-6, 8, -4, true))->toBe(12)
        ->and(Binary64Arithmetic::multiplyDivide(-6, 9, 4, true))->toBe(-13.5)
        ->and(pack('E', Binary64Arithmetic::multiplyDivide(-0.0, -1, -3)))->toBe(pack('E', -0.0));
});
