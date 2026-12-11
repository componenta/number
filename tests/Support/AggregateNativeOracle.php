<?php

declare(strict_types=1);

namespace Componenta\Number\Tests\Support;

use Componenta\Number\Exception\NumberExceptionInterface;
use Componenta\Number\Exception\NumberOverflowException;
use Componenta\Number\NumericAggregate as A;
use Componenta\Number\NativeResultMode;

/**
 * Independent native-width public contract witnesses. Expected floating
 * bits were computed using Python Fraction and a single binary64 conversion.
 * @return \Generator<int, array{array{string, string}, array{string, string}, string}>
 */
function aggregateNativeCases(): \Generator
{
    $wide = 1.0 + 2.0 ** -52;
    $wide32 = 1.0 - 2.0 ** -32;
    $tiny = 2.0 ** -1074;
    $width = PHP_INT_SIZE * 8;
    $maximum = PHP_INT_MAX;
    $minimum = PHP_INT_MIN;
    $native64 = PHP_INT_SIZE === 8;
    $resource = ['e', 'NumberResourceLimitException'];
    $overflow = ['e', 'NumberOverflowException'];
    $negativeZero = ['f', '8000000000000000'];
    $wideBoundary = ['f', '3ff0020000000001'];
    $inside = -(float) $minimum - ($native64 ? 1024.0 : 1.0);
    $below = (float) $minimum - ($native64 ? 2048.0 : 2.0 ** -21);
    $cases = [
        ['32-bit coefficient followed by a native factor', 'product', [$wide32, 3], null,
            ['f', '4007ffffffe80000']],
        ['another wide factor after reaching the coefficient budget', 'product',
            [$wide32, $wide32, $wide32], 64, $resource],
        ['wide factor after pending at inclusive limit', 'product', [2049, $wide, 2.0 ** -11], 64, $wideBoundary],
        ['pending after wide factor at inclusive limit', 'product', [$wide, 2049, 2.0 ** -11], 64, $wideBoundary],
        ['wide coefficient exceeds limit', 'product', [2049, $wide, 3, 2.0 ** -11], 64, $resource],
        ['wide coefficient exceeds limit before signed zero', 'product', [2049, $wide, 3, -0.0], 64, $negativeZero],
        // (2^52+1)^2 has exactly 105 odd coefficient bits. The exact
        // dyadic product rounds to 1 + 2*2^-52. Resource limits do not
        // depend on native factor batching or the rounded result.
        ['two wide coefficients at the exact bit budget', 'product', [$wide, $wide], 105, ['f', '3ff0000000000002']],
        ['two wide coefficients just beyond budget', 'product', [$wide, $wide], 104, $resource],
        ['third wide coefficient beyond budget', 'product', [$wide, $wide, $wide], 105, $resource],
        ['late signed zero after wide coefficient budget failure', 'product', [$wide, $wide, $wide, -0.0], 105, $negativeZero],
        ['wide coefficient budget with late invalid input', 'product', [$wide, $wide, $wide, 0.0, NAN], 105, ['e', 'InvalidNumberException']],
        ['largest native positive batch', 'product', [$maximum, 1], null, ['i', (string) $maximum]],
        ['largest native negative batch with sign reversal', 'product', [-$maximum, -1], null, ['i', (string) $maximum]],
        ['batch crossing native limit with later float', 'product', [$maximum, 3, 0.5], 128,
            ['f', $native64 ? '43e8000000000000' : '41e7ffffffd00000']],
        ['batch crossing exact native-width resource limit', 'product', [$maximum, 3, 0.5], $width, $resource],
        ['minimum integer with later float', 'product', [$minimum, -1, 0.5], null,
            ['f', $native64 ? '43d0000000000000' : '41d0000000000000']],
        ['negative underflow below midpoint', 'product', [-$tiny, 0.25], null, $negativeZero],
        ['positive underflow exactly at midpoint', 'product', [$tiny, 0.5], null, ['f', '0000000000000000']],
        // The large factors reach an exact exponent of 64 * 1023 + 64.
        // Multiplying by their reciprocals cancels that exponent exactly.
        ['large powers cancel against their reciprocals', 'product', [
            ...array_fill(0, 64, 2.0 ** 1023),
            2.0 ** 64,
            2.0 ** -64,
            ...array_fill(0, 64, 2.0 ** -1023),
        ], null, ['f', '3ff0000000000000']],
        ['coefficient contributes carry to split exponent', 'product',
            [...array_fill(0, 65, 2.0 ** 1000), 2.0 ** 535, 3], null, $overflow],
        ['exact binary64 overflow midpoint', 'product', [(1 << 27) - 1, (1 << 27) + 1, 2.0 ** 970], null, $overflow],
        ['below binary64 overflow midpoint', 'product', [(1 << 27) - 1, 1 << 27, 2.0 ** 970], null,
            ['f', '7feffffffc000000']],
        ['integral float at native minimum', 'sum', [(float) $minimum, $maximum], null, ['f', 'bff0000000000000']],
        ['mean with integral float at native minimum', 'average', [(float) $minimum, $maximum], null, ['f', 'bfe0000000000000']],
        ['exclusive positive native bound', 'sum', [-(float) $minimum, $minimum, 1], null, ['f', '3ff0000000000000']],
        ['mean at exclusive positive native bound', 'average', [-(float) $minimum, $minimum, 1], null, ['f', '3fd5555555555555']],
        ['integral float below positive native bound', 'sum', [$inside, $minimum], null,
            ['f', $native64 ? 'c090000000000000' : 'bff0000000000000']],
        ['float below native minimum', 'sum', [$below, $maximum, 1], null,
            ['f', $native64 ? 'c0a0000000000000' : 'bea0000000000000']],
        ['integral float below native minimum', 'sum', [2.0 * (float) $minimum, $maximum, 1], null,
            ['f', $native64 ? 'c3e0000000000000' : 'c1e0000000000000']],
        ['fractional inputs must never be truncated by native accumulation', 'sum', [0.5, 0.25], null, ['f', '3fe8000000000000']],
        ['nonzero exact mean is not reset prematurely', 'average', [0.125, 0.25, 0.5], null, ['f', '3fd2aaaaaaaaaaab']],
        ['signed float zero retains result type even on integer overflow', 'sum', [-0.0, $maximum, $maximum], null,
            ['f', $native64 ? '43f0000000000000' : '41efffffffc00000']],
        ['signed float zero contributes to the mean count', 'average', [-0.0, 3, 4, 0], null, ['f', '3ffc000000000000']],
        ['exact cancellation discards prior nonzero native state', 'sum', [7, 0.125, -7, -0.125, 3], null, ['f', '4008000000000000']],
        ['mean after exact cancellation counts all operands', 'average', [7, 0.125, -7, -0.125, 3], null, ['f', '3fe3333333333333']],
        ['fractional result after exact cancellation', 'sum', [7, 0.125, -7, -0.125, 0.25, 2], null, ['f', '4002000000000000']],
        ['integer result after overflow cancellation', 'sum', [$maximum, 1, $minimum, 1], null, ['i', '1']],
        ['exact integer cancellation keeps native zero', 'sum', [$maximum, 1, $minimum], null, ['i', '0']],
        ['native overflow with integral float recovers', 'sum', [(float) $minimum, -1, 1], null,
            ['f', $native64 ? 'c3e0000000000000' : 'c1e0000000000000']],
        ['fractional cancellation of positive native boundary', 'sum', [-(float) $minimum, -0.5, $minimum], null, ['f', 'bfe0000000000000']],
        ['rounding sticky bit after integer cancellation', 'sum', [$maximum, 1, $minimum, 1.0, 2.0 ** -53, $tiny], null, ['f', '3ff0000000000001']],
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
        // Integer preference applies to the actual represented input.
        // Exact sums and means below are independent rational references.
        ['preferred empty sum', 'sum-prefer-integer', [], null, ['i', '0']],
        ['preferred empty average', 'average-prefer-integer', [], null, ['e', 'NumberDomainException']],
        ['preferred integral float sum', 'sum-prefer-integer', [2.0, 4.0], null, ['i', '6']],
        ['preferred integral float mean', 'average-prefer-integer', [2.0, 4.0], null, ['i', '3']],
        ['preferred positive overflow', 'sum-prefer-integer', [$maximum, 1], null,
            ['f', $native64 ? '43e0000000000000' : '41e0000000000000']],
        ['preferred negative overflow', 'sum-prefer-integer', [$minimum, -1], null,
            ['f', $native64 ? 'c3e0000000000000' : 'c1e0000000200000']],
        ['preferred exclusive upper bound remains floating', 'sum-prefer-integer', [-(float) $minimum, $minimum, 1], null,
            ['f', '3ff0000000000000']],
        ['preferred exact maximum mean', 'average-prefer-integer', [$maximum, $maximum], null, ['i', (string) $maximum]],
        ['preferred exact minimum mean', 'average-prefer-integer', [$minimum, $minimum], null, ['i', (string) $minimum]],
        ['preferred overflow cancellation', 'sum-prefer-integer', [$maximum, 1, $minimum], null, ['i', '0']],
        ['preferred fractional inputs keep floating mean', 'average-prefer-integer', [0.5, 1.5], null, ['f', '3ff0000000000000']],
        ['preferred fractional inputs keep floating sum', 'sum-prefer-integer', [0.5, 1.5], null, ['f', '4000000000000000']],
        ['preferred cancellation of mixed integral inputs', 'sum-prefer-integer', [$maximum, 1.0, -$maximum], null, ['i', '1']],
        ['preferred nonintegral mean', 'average-prefer-integer', [$maximum, 1.0, -$maximum], null, ['f', '3fd5555555555555']],
        ['preferred negative underflow mean', 'average-prefer-integer', [-$tiny, 0.0], null, $negativeZero],
        ['preferred inclusive minimum normalizes', 'sum-prefer-integer', [(float) $minimum, $maximum], null, ['i', '-1']],
        ['preferred inclusive minimum mean', 'average-prefer-integer', [(float) $minimum, $maximum], null, ['f', 'bfe0000000000000']],
        ['preferred width-dependent integral float cancellation', 'sum-prefer-integer', [1e16, 1.0, -1e16], null,
            $native64 ? ['i', '1'] : ['f', '3ff0000000000000']],
        ['preferred invalid sum operand', 'sum-prefer-integer', [1, '2'], null, ['e', 'InvalidNumberException']],
        ['preferred invalid mean operand', 'average-prefer-integer', [1, NAN], null, ['e', 'InvalidNumberException']],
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
                'sum-prefer-integer' => A::sum($values, NativeResultMode::PreferInteger),
                'product' => $budget === null ? A::product($values) : A::product($values, $budget),
                'average' => A::average($values),
                'average-prefer-integer' => A::average($values, NativeResultMode::PreferInteger),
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
