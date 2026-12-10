<?php

declare(strict_types=1);

namespace Componenta\Number\Tests\Support;

use Componenta\Number\BaseConverter;
use Componenta\Number\Exception\InvalidNumberException;
use Componenta\Number\Exception\NumberDomainException;
use Componenta\Number\Exception\NumberOverflowException;
use Componenta\Number\IntegerMath;
use Componenta\Number\Internal\UnsignedDecimal;
use Componenta\Number\Internal\UnsignedBinary;
use Componenta\Number\Internal\DyadicArithmetic;
use Componenta\Number\Internal\PowerInterval;
use Componenta\Number\FloatMath;

final class ArithmeticDeadlineExceeded extends \RuntimeException {}

/**
 * Test-only guard for small, bounded arithmetic examples. Treat a PHP
 * diagnostic as a failure immediately, rather than letting an invalid
 * index or coercion repeat until the mutation worker times out.
 *
 * When PCNTL is available, also require these tiny examples to finish
 * within a generous two-second wall-clock budget. Never replace an
 * existing signal handler or an already active alarm. The budget is
 * not a timing assertion for arbitrary-size public library operations.
 */
function guardedArithmeticCall(callable $operation): mixed
{
    $diagnostics = E_WARNING | E_NOTICE | E_USER_WARNING | E_USER_NOTICE | E_DEPRECATED | E_USER_DEPRECATED;
    $previousReporting = error_reporting();
    error_reporting($previousReporting | $diagnostics);
    set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
        if (($severity & error_reporting()) === 0) {
            return false;
        }
        throw new \ErrorException($message, 0, $severity, $file, $line);
    }, $diagnostics);

    $armed = false;
    $previousAsync = false;
    try {
        if (function_exists('pcntl_alarm') && function_exists('pcntl_signal')
            && function_exists('pcntl_signal_get_handler') && function_exists('pcntl_async_signals')
            && pcntl_signal_get_handler(SIGALRM) === SIG_DFL) {
            $remaining = pcntl_alarm(0);
            if ($remaining !== 0) {
                pcntl_alarm($remaining);
            } else {
                if (!pcntl_signal(SIGALRM, static function (): never {
                    throw new ArithmeticDeadlineExceeded('Small arithmetic contract did not terminate within two seconds.');
                })) {
                    throw new \RuntimeException('Unable to install arithmetic deadline handler.');
                }
                $armed = true;
                $previousAsync = pcntl_async_signals(true);
                pcntl_alarm(2);
            }
        }
        return $operation();
    } finally {
        if ($armed) {
            pcntl_alarm(0);
            pcntl_signal(SIGALRM, SIG_DFL);
            pcntl_async_signals($previousAsync);
        }
        restore_error_handler();
        error_reporting($previousReporting);
    }
}

/** Classify documented numerical exceptions only; diagnostic and deadline failures propagate. */
function arithmeticOutcome(callable $operation): mixed
{
    try {
        return guardedArithmeticCall($operation);
    } catch (InvalidNumberException | NumberDomainException | NumberOverflowException $error) {
        return get_class($error);
    }
}

/** @return \Generator<int, array{mixed, mixed, string}> */
function arithmeticCompletionCases(string $group): \Generator
{
    if ($group === 'radix') {
        // Invalid radix must be rejected before the zero shortcut or
        // any loop. In particular radix one cannot reduce a nonzero value.
        foreach ([1, 0, -1, 37, PHP_INT_MIN, PHP_INT_MAX] as $radix) {
            foreach ([0, 1, -1, PHP_INT_MIN, PHP_INT_MAX] as $value) {
                yield [arithmeticOutcome(fn () => BaseConverter::format($value, $radix)),
                    InvalidNumberException::class, "format invalid radix/$value/$radix"];
            }
            yield [arithmeticOutcome(fn () => BaseConverter::parse('0', $radix)),
                InvalidNumberException::class, "parse invalid radix/$radix"];
            yield [arithmeticOutcome(fn () => BaseConverter::convert('0', 10, $radix)),
                InvalidNumberException::class, "convert invalid target/$radix"];
            yield [arithmeticOutcome(fn () => BaseConverter::convert('0', $radix, 10)),
                InvalidNumberException::class, "convert invalid source/$radix"];
        }
        foreach ([[0, 2, '0'], [1, 2, '1'], [-1, 2, '-1'], [35, 36, 'z'], [-35, 36, '-z'], [255, 16, 'ff']] as [$value, $radix, $text]) {
            yield [arithmeticOutcome(fn () => BaseConverter::format($value, $radix)), $text, "format/$value/$radix"];
            yield [arithmeticOutcome(fn () => BaseConverter::parse($text, $radix)), $value, "parse/$value/$radix"];
        }
        return;
    }
    if ($group === 'integer') {
        foreach ([
            ['checkedPower', [0, 0], 1], ['checkedPower', [1, PHP_INT_MAX], 1],
            ['checkedPower', [-1, PHP_INT_MAX], -1], ['checkedPower', [0, 1], 0],
            ['checkedPower', [2, 10], 1024], ['checkedPower', [-2, 3], -8],
            ['checkedPower', [2, PHP_INT_SIZE * 8 - 1], NumberOverflowException::class],
            ['checkedPower', [1, -1], NumberDomainException::class],
            ['gcd', [12, 8], 4], ['gcd', [-12, 8], 4], ['gcd', [8, 12], 4],
            ['gcd', [1, 1], 1], ['gcd', [0, 0], 0], ['gcd', [0, 8], 8],
            ['gcd', [PHP_INT_MIN, 2], 2], ['gcd', [PHP_INT_MIN, 0], NumberOverflowException::class],
            ['factorial', [0], 1], ['factorial', [1], 1], ['factorial', [2], 2], ['factorial', [5], 120],
            ['factorial', [PHP_INT_MAX], NumberOverflowException::class],
            ['fibonacci', [0], 0], ['fibonacci', [1], 1], ['fibonacci', [2], 1], ['fibonacci', [10], 55],
            ['fibonacci', [PHP_INT_MAX], NumberOverflowException::class],
        ] as $i => [$method, $arguments, $expected]) {
            yield [arithmeticOutcome(fn () => IntegerMath::$method(...$arguments)), $expected, "integer/$method/$i"];
        }
        return;
    }
    if ($group === 'binary') {
        // A bounded carry/borrow chain on either native limb width.
        // Derive the expected bit strings from exact powers of two.
        $width = PHP_INT_SIZE * 8;
        $ones = str_repeat('1', $width);
        $power = '1' . str_repeat('0', $width);
        foreach ([
            ['add', [$power, '0'], $power],
            ['add', ['0', $power], $power],
            ['add', [$ones, '1'], $power],
            ['add', ['1', $ones], $power],
            ['subtract', [$power, '1'], $ones],
            ['subtract', [$power, $power], '0'],
            // (2^w-1)^2 = 2^(2w)-2^(w+1)+1.
            ['multiply', [$ones, $ones], str_repeat('1', $width - 1) . str_repeat('0', $width) . '1'],
            ['multiply', [$power, '11'], '11' . str_repeat('0', $width)],
            ['multiply', [$power, '0'], '0'],
            // (2^w + 1) / 2^w gives quotient and remainder one.
            ['divide', ['1' . str_repeat('0', $width - 1) . '1', $power], ['1', '1']],
            ['divide', ['1' . str_repeat('0', $width - 1) . '1', '11'], [ltrim(str_repeat('01', intdiv($width, 2)), '0'), '10']],
            ['divide', [$power, '1'], [$power, '0']],
            ['divide', ['11', $power], ['0', '11']],
        ] as $i => [$method, $arguments, $expected]) {
            yield [guardedArithmeticCall(fn () => UnsignedBinary::$method(...$arguments)),
                $expected, "binary/$method/$i"];
        }
        return;
    }
    if ($group === 'dyadic') {
        // Small, exactly representable inputs, including a wide padded
        // radicand and an inaccurate root estimate. Every operation has
        // a known mathematical result and must terminate.
        foreach ([
            ['decompose', [1.25], [1, '101', -2]],
            ['decompose', [-5e-324], [-1, '1', -1074]],
            ['product', [[0, '0', 0], [1, '11', 0]], [0, '0', 0]],
            ['rootBound', [[1, '1001', 0], 64, false], [1, '11', 0]],
            ['rootBound', [[1, '1001', 0], 64, true], [1, '11', 0]],
            ['rootBound', [[1, '11', 0], 4, false], [1, '1101', -3]],
            ['rootBound', [[1, '11', 0], 4, true], [1, '111', -2]],
            ['roundedRoot', [[1, '1001', 0], [1, '1', 0], 2, 0.0], 3.0],
            ['roundedRoot', [[1, '11011', 0], [1, '1', 0], 3, 0.0], 3.0],
            ['quotient', [[1, '1', 0], [1, '11', 0]], 0.3333333333333333],
        ] as $i => [$method, $arguments, $expected]) {
            yield [guardedArithmeticCall(fn () => DyadicArithmetic::$method(...$arguments)),
                $expected, "dyadic/$method/$i"];
        }
        // Check the two sides of the native width cutoff. These ratios
        // are just above 2 and 1/2, in units of the smallest subnormal.
        $width = PHP_INT_SIZE * 8;
        $maximum = str_repeat('1', $width);
        $signedMaximum = str_repeat('1', $width - 1);
        $nearMaximum = str_repeat('1', $width - 2) . '01';
        // Compare binary64 bytes so the sign of underflow is observable.
        foreach ([
            [[$maximum, -1074], [$signedMaximum, 0], '0000000000000002'],
            [[$signedMaximum, -1074], [$nearMaximum, 0], '0000000000000001'],
            [['1', -1076], ['1', 0], '0000000000000000'],
            [['1', 1024], ['1', 0], '7ff0000000000000'],
        ] as $i => [$numerator, $denominator, $positiveBits]) {
            $negativeBits = dechex(hexdec($positiveBits[0]) + 8) . substr($positiveBits, 1);
            foreach ([1 => $positiveBits, -1 => $negativeBits] as $sign => $expected) {
                $actual = guardedArithmeticCall(fn () => DyadicArithmetic::quotient([$sign, ...$numerator], [1, ...$denominator]));
                yield [bin2hex(pack('E', $actual)), $expected, "dyadic/quotient-boundary/$i/$sign"];
            }
        }
        return;
    }
    if ($group === 'power') {
        // 4^3 = 64 exactly, with no fractional root steps.
        $expected = [1, '1', 6];
        yield [guardedArithmeticCall(fn () => PowerInterval::calculate([1, '1', 2], '11', 0, 16, 2048)),
            [$expected, $expected], 'power/exact power of two'];
        // (81/16)^(3/4) = (3/2)^3 = 27/8. No transcendental
        // approximation or implementation-specific branch is asserted.
        $expected = [1, '11011', -3];
        yield [guardedArithmeticCall(fn () => PowerInterval::calculate([1, '1010001', -4], '11', 2, 16, 2048)),
            [$expected, $expected], 'power/exact fourth root and cube'];
        foreach ([
            [81.0, 0.25, 3.0],
            [81.0, 0.75, 27.0],
            [16.0, -0.75, 0.125],
            [1.5, 3.0, 3.375],
            [1.5, -2.0, 0.4444444444444444],
            [5e-324, 5e-324, 1.0],
        ] as $i => [$value, $exponent, $result]) {
            yield [guardedArithmeticCall(fn () => FloatMath::power($value, $exponent)),
                $result, "power/public/$i"];
        }
        return;
    }
    if ($group !== 'decimal') {
        throw new \LogicException('Unknown arithmetic completion group.');
    }
    // Exact coefficients from powers of two/five and their integer
    // products. Include zero, exhausted limits, nondivisible tails and
    // coefficients that force the multi-limb paths on both widths.
    foreach ([
        // A nonzero extraction limit must stop before all factors are removed.
        ['8', 2, 1, [1, '4']],
        ['0', 2, null, [0, '0']], ['0', 5, null, [0, '0']],
        ['2', 2, 0, [0, '2']], ['6', 2, null, [1, '3']], ['125', 5, null, [3, '1']],
        ['17', 2, null, [0, '17']], ['1', 5, null, [0, '1']],
        ['1311113216', 2, 17, [17, '10003']], // 10003 × 2^17.
        // A single factor is exact even when the first block division is not.
        ['200000000000000000002', 2, null, [1, '100000000000000000001']],
        ['500000000000000000005', 5, null, [1, '100000000000000000001']],
        // Stop at the requested valuation even when more factors remain.
        // 33 × 2^55 leaves 33 × 2^22 after removing 33 factors of two.
        ['1188950301625810944', 2, 33, [33, '138412032']],
        // 2^28 × 5^14 leaves exactly 2^28 after removing the fives.
        ['1638400000000000000', 5, 14, [14, '268435456']],
        // 2^66 reduces to one exactly; no diagnostic is permitted when
        // extraction consumes the last remaining multi-limb coefficient.
        ['73786976294838206464', 2, null, [66, '1']],
        ['18446744073709551616', 2, null, [64, '1']],
        ['55340232221128654848', 2, null, [64, '3']],
        ['55340232221128654848', 2, 63, [63, '6']],
        ['55340232221128654848', 2, 0, [0, '55340232221128654848']],
        ['23283064365386962890625', 5, null, [32, '1']],
        ['69849193096160888671875', 5, null, [32, '3']],
        ['69849193096160888671875', 5, 31, [31, '15']],
        ['18446744073709551618', 5, null, [0, '18446744073709551618']],
    ] as $i => [$value, $factor, $limit, $expected]) {
        yield [arithmeticOutcome(fn () => UnsignedDecimal::factorOut($value, $factor, $limit)), $expected, "factor/$i"];
    }
    foreach ([
        ['add', ['0', '0'], '0'], ['add', ['9', '1'], '10'],
        ['add', ['999999999999999999999999', '1'], '1000000000000000000000000'],
        ['add', ['1', '999999999999999999999999'], '1000000000000000000000000'],
        ['subtract', ['1000000000000000000000000', '1'], '999999999999999999999999'],
        ['subtract', ['1000000000000000000000000', '1000000000000000000000000'], '0'],
        ['multiply', ['0', '999999999999999999999999'], '0'],
        ['multiply', ['99999999999999999999', '99999999999999999999'], '9999999999999999999800000000000000000001'],
        ['isDivisible', ['0', '17'], true], ['isDivisible', ['6', '3'], true],
        ['isDivisible', ['7', '3'], false], ['isDivisible', ['1000000000000000000000000', '1000000000000'], true],
        ['isDivisible', ['1000000000000000000000001', '1000000000000'], false],
        ['isDivisible', ['4999999995000000000000000000999999999', '5000000000000000000000000001'], true],
        ['isDivisible', ['4999999995000000000000000001000000000', '5000000000000000000000000001'], false],
        // At each limb width, (B - 1) times a two-limb divisor whose leading
        // limb is B/2. The quotient is exact at the maximum limb digit.
        ['isDivisible', ['500049980001', '50009999'], true],
        ['isDivisible', ['500049980002', '50009999'], false],
        ['isDivisible', ['500000000499999998000000001', '500000000999999999'], true],
        ['isDivisible', ['500000000499999998000000002', '500000000999999999'], false],
    ] as $i => [$method, $arguments, $expected]) {
        yield [arithmeticOutcome(fn () => UnsignedDecimal::$method(...$arguments)), $expected, "decimal/$method/$i"];
    }
}
