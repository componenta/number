<?php

declare(strict_types=1);

namespace Componenta\Number\Tests\Support;

use Componenta\Number\Exception\NumberExceptionInterface;
use Componenta\Number\Exception\NumberOverflowException;
use Componenta\Number\NumericAggregate as A;

/**
 * Independent native-width public contract witnesses. Expected floating
 * bits were computed using Python Fraction and a single binary64 conversion.
 * @return \Generator<int, array{array{string, string}, array{string, string}, string}>
 */
function aggregateNativeCases(): \Generator
{
    $wide = 1.0 + 2.0 ** -52;
    $tiny = 2.0 ** -1074;
    $width = PHP_INT_SIZE * 8;
    $maximum = PHP_INT_MAX;
    $minimum = PHP_INT_MIN;
    $native64 = PHP_INT_SIZE === 8;
    $resource = ['e', 'NumberResourceLimitException'];
    $overflow = ['e', 'NumberOverflowException'];
    $negativeZero = ['f', '8000000000000000'];
    $wideBoundary = ['f', '3ff0020000000001'];
    $cases = [
        ['wide factor after pending at inclusive limit', 'product', [2049, $wide, 2.0 ** -11], 64, $wideBoundary],
        ['pending after wide factor at inclusive limit', 'product', [$wide, 2049, 2.0 ** -11], 64, $wideBoundary],
        ['wide coefficient exceeds limit', 'product', [2049, $wide, 3, 2.0 ** -11], 64, $resource],
        ['wide coefficient exceeds limit before signed zero', 'product', [2049, $wide, 3, -0.0], 64, $negativeZero],
        ['largest native positive batch', 'product', [$maximum, 1], null, ['i', (string) $maximum]],
        ['largest native negative batch with sign reversal', 'product', [-$maximum, -1], null, ['i', (string) $maximum]],
        ['batch crossing native limit with later float', 'product', [$maximum, 3, 0.5], 128,
            ['f', $native64 ? '43e8000000000000' : '41e7ffffffd00000']],
        ['batch crossing exact native-width resource limit', 'product', [$maximum, 3, 0.5], $width, $resource],
        ['minimum integer with later float', 'product', [$minimum, -1, 0.5], null,
            ['f', $native64 ? '43d0000000000000' : '41d0000000000000']],
        ['negative underflow below midpoint', 'product', [-$tiny, 0.25], null, $negativeZero],
        ['positive underflow exactly at midpoint', 'product', [$tiny, 0.5], null, ['f', '0000000000000000']],
        ['coefficient contributes carry to split exponent', 'product',
            [...array_fill(0, 65, 2.0 ** 1000), 2.0 ** 535, 3], null, $overflow],
        ['exact binary64 overflow midpoint', 'product', [(1 << 27) - 1, (1 << 27) + 1, 2.0 ** 970], null, $overflow],
        ['below binary64 overflow midpoint', 'product', [(1 << 27) - 1, 1 << 27, 2.0 ** 970], null,
            ['f', '7feffffffc000000']],
        ['exact rational mean avoids double rounding', 'average', [1.0, 2.0 ** -53, 0.0], null,
            ['f', '3fd5555555555556']],
        ['cancellation after native integer overflow', 'sum', [$maximum, $maximum, -$maximum, -$maximum, 1, 0.0], null,
            ['f', '3ff0000000000000']],
        ['floating upper native boundary', 'max', [(float) $maximum, $maximum], null,
            ['f', $native64 ? '43e0000000000000' : '41dfffffffc00000']],
        ['first integer at lower native boundary', 'min', [$minimum, (float) $minimum], null,
            ['i', (string) $minimum]],
        ['first negative zero tied with integer zero', 'max', [-0.0, 0], null, $negativeZero],
        ['integer product exceeds budget before the source ends', 'product', array_fill(0, 3 * $width, 3), $width, $overflow],
        ['late float after product budget exhaustion', 'product', [...array_fill(0, 3 * $width, 3), 0.5], $width, $resource],
        ['late zero and sign after product budget exhaustion', 'product', [...array_fill(0, 3 * $width, 3), 0, -0.5], $width, $negativeZero],
        ['invalid value after product budget exhaustion', 'product', [...array_fill(0, 3 * $width, 3), 0, INF], $width,
            ['e', 'InvalidNumberException']],
    ];

    foreach ($cases as [$label, $operation, $operands, $budget, $expected]) {
        $values = (static function () use ($operands): \Generator {
            foreach ($operands as $operand) {
                yield 'repeated' => $operand;
            }
        })();
        try {
            $value = match ($operation) {
                'sum' => A::sum($values),
                'product' => $budget === null ? A::product($values) : A::product($values, $budget),
                'average' => A::average($values),
                'min' => A::min($values),
                'max' => A::max($values),
            };
            $actual = is_int($value) ? ['i', (string) $value] : ['f', bin2hex(pack('E', $value))];
        } catch (NumberExceptionInterface $error) {
            $actual = ['e', (new \ReflectionClass($error))->getShortName()];
        }
        yield [$actual, $expected, $label];
    }

    yield from aggregateSourceCases();
}

/** @return \Generator<int, array{array{string, string}, array{string, string}, string}> */
function aggregateSourceCases(): \Generator
{
    foreach (['sum', 'product', 'average', 'min', 'max'] as $method) {
        $source = (static function (): \Generator {
            yield 0;
            yield '1';
            throw new \RuntimeException('Source must not advance past an invalid operand.');
        })();
        $actual = ['none', ''];
        try {
            A::$method($source);
        } catch (NumberExceptionInterface|\RuntimeException $error) {
            $actual = ['e', (new \ReflectionClass($error))->getShortName()];
        }
        yield [$actual, ['e', 'InvalidNumberException'], "$method/invalid operand before source failure"];

        // The iterator may throw an exception of the same type as an
        // arithmetic overflow. The original instance must propagate.
        $failure = new NumberOverflowException('Source failure');
        $source = (static function () use ($failure): \Generator {
            yield PHP_INT_MAX;
            yield 2;
            throw $failure;
        })();
        $actual = ['none', ''];
        try {
            A::$method($source);
        } catch (NumberExceptionInterface|\RuntimeException $error) {
            $actual = ['source', $error === $failure ? 'original' : 'different'];
        }
        yield [$actual, ['source', 'original'], "$method/source exception identity"];
    }

    $source = (static function (): \Generator {
        throw new \RuntimeException('Invalid budget must be rejected before reading the source.');
        yield 1;
    })();
    $actual = ['none', ''];
    try {
        A::product($source, PHP_INT_SIZE * 8 - 1);
    } catch (NumberExceptionInterface|\RuntimeException $error) {
        $actual = ['e', (new \ReflectionClass($error))->getShortName()];
    }
    yield [$actual, ['e', 'NumberDomainException'], 'product/invalid budget before source failure'];
}
