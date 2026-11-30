<?php

declare(strict_types=1);

namespace Componenta\Number\Tests\Support;

use Componenta\Number\BaseConverter;
use Componenta\Number\Exception\InvalidNumberException;
use Componenta\Number\Exception\NumberDomainException;
use Componenta\Number\Exception\NumberOverflowException;
use Componenta\Number\IntegerMath;
use Componenta\Number\Internal\UnsignedDecimal;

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
    set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
        if (($severity & error_reporting()) === 0) {
            return false;
        }
        throw new \ErrorException($message, 0, $severity, $file, $line);
    }, E_WARNING | E_NOTICE | E_USER_WARNING | E_USER_NOTICE | E_DEPRECATED | E_USER_DEPRECATED);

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
    if ($group !== 'decimal') {
        throw new \LogicException('Unknown arithmetic completion group.');
    }
    // Exact coefficients from powers of two/five and their integer
    // products. Include zero, exhausted limits, nondivisible tails and
    // coefficients that force the multi-limb paths on both widths.
    foreach ([
        ['0', 2, null, [0, '0']], ['0', 5, null, [0, '0']],
        ['2', 2, 0, [0, '2']], ['6', 2, null, [1, '3']], ['125', 5, null, [3, '1']],
        ['17', 2, null, [0, '17']], ['1', 5, null, [0, '1']],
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
    ] as $i => [$method, $arguments, $expected]) {
        yield [arithmeticOutcome(fn () => UnsignedDecimal::$method(...$arguments)), $expected, "decimal/$method/$i"];
    }
}
