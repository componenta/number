<?php

declare(strict_types=1);

namespace Componenta\Number\Tests\Support;

use Componenta\Number\Exception\InvalidNumberException;
use Componenta\Number\Exception\NumberOverflowException;
use Componenta\Number\Internal\NumericValueComparator;
use Componenta\Number\NumberParser;
use Componenta\Number\NumericComparator;
use Componenta\Number\NumericRange;

/** @return array{string, string|null} */
function classifyIntegerConversion(callable $operation): array
{
    try {
        $value = $operation();
        if (!is_int($value)) {
            throw new \RuntimeException('Expected native integer.');
        }

        return ['value', (string) $value];
    } catch (InvalidNumberException) {
        return ['invalid', null];
    } catch (NumberOverflowException) {
        return ['overflow', null];
    }
}

/** @return \Generator<int, array{mixed, mixed, string}> */
function decimalRepresentationCases(string $group): \Generator
{
    $fixture = json_decode(
        file_get_contents(__DIR__.'/../Fixtures/decimal-representation-oracle.json'),
        true,
        flags: JSON_THROW_ON_ERROR,
    );
    foreach ($fixture as $index => $row) {
        $input = $row['input'];
        $label = "$group/$index";
        switch ($group) {
            case 'normalize':
                $normalized = NumericValueComparator::normalize($input);
                yield [is_array($normalized), true, "$label valid representation"];
                if ($normalized === null) {
                    continue 2;
                }
                [$sign, $digits, $order, $scale] = $normalized;
                yield [$sign, $row['sign'], "$label sign"];
                yield [preg_match('/\A(?:0|[1-9][0-9]*)\z/', $digits), 1, "$label coefficient grammar"];
                yield [rtrim($digits, '0') ?: '0', $row['coefficient'], "$label exact coefficient"];
                yield [$order, $row['order'], "$label exact decimal order"];
                // Permit removing any number of trailing zero digits:
                // the stored scale must compensate exactly for the chosen
                // coefficient length. No internal branch or spelling is fixed.
                yield [$scale, $row['scales'][strlen($digits)] ?? null, "$label exact decimal scale"];
                break;
            case 'parse':
                $expected = $row['integer'][PHP_INT_SIZE * 8];
                yield [classifyIntegerConversion(fn () => NumberParser::parseInt($input)), $expected, "$label strict integral conversion"];
                yield [
                    NumberParser::tryParseInt($input),
                    $expected[0] === 'value' ? (int) $expected[1] : null,
                    "$label nullable integral conversion",
                ];
                if ($row['plain']) {
                    yield [classifyIntegerConversion(fn () => NumberParser::parse($input)), $expected, "$label native lexical type"];
                }
                break;
            case 'parity':
                yield [NumericComparator::isNumeric($input), true, "$label decimal grammar"];
                yield [NumericComparator::isIntegral($input), $row['parity'] !== null, "$label integrality"];
                yield [NumericComparator::isEven($input), $row['parity'] === 0, "$label even"];
                yield [NumericComparator::isOdd($input), $row['parity'] === 1, "$label odd"];
                break;
            case 'comparison':
                $equivalent = $row['equivalent'];
                $next = $row['nextValue'];
                yield [NumericComparator::compareDecimal($input, $equivalent), 0, "$label equivalent spelling"];
                yield [NumericComparator::tryCompareDecimal($input, $next), $row['orderToNext'], "$label adjacent decimal coefficient"];
                yield [NumericComparator::compareDecimal($next, $input), -$row['orderToNext'], "$label reverse order"];
                $range = new NumericRange($equivalent, $equivalent);
                yield [$range->contains($input), true, "$label singleton membership"];
                yield [$range->contains($next), false, "$label singleton exclusion"];
                yield [$range->clamp($input), $input, "$label original equal representation"];
                break;
            default:
                throw new \LogicException("Unknown decimal representation group: $group");
        }
    }
}

/** @return \Generator<int, array{mixed, mixed, string}> */
function nativeDecimalCases(): \Generator
{
    // Ordered independently by their exact native integer values.
    $values = [PHP_INT_MIN, PHP_INT_MIN + 1, -101, -10, -1, 0, 1, 10, 101, PHP_INT_MAX - 1, PHP_INT_MAX];
    foreach ($values as $i => $value) {
        $digits = ltrim((string) $value, '-');
        $expected = $value === 0
            ? [0, '0', [0, '0'], [0, '0']]
            : [$value < 0 ? -1 : 1, $digits, [1, (string) strlen($digits)], [0, '0']];
        yield [NumericValueComparator::normalize($value), $expected, "native normalization/$i"];
        yield [NumericComparator::compareDecimal($value, (string) $value), 0, "integer decimal identity/$i"];
        foreach ($values as $j => $other) {
            $order = $i <=> $j;
            yield [NumericComparator::compareDecimal($value, $other), $order, "native integer decimal order/$i/$j"];
            yield [NumericComparator::tryCompareDecimal($value, $other), $order, "nullable native decimal order/$i/$j"];
        }
    }

    $floats = [-PHP_FLOAT_MAX, -1.0, -5e-324, -0.0, 5e-324, 1.0, PHP_FLOAT_MAX];
    foreach ($floats as $i => $value) {
        foreach ($floats as $j => $other) {
            yield [NumericComparator::compareDecimal($value, $other), $i <=> $j, "native binary64 decimal order/$i/$j"];
        }
    }

    // An exact divisor decomposition has a separately meaningful
    // factorization and scale contract: coefficient = 2^a * 5^b * c,
    // with c coprime to ten. Neither the cache nor its use is asserted.
    foreach ([
        ['120', [2, 0, '3', [1, '1']]],
        ['7500', [0, 2, '3', [1, '2']]],
        ['-120.00', [2, 0, '3', [1, '1']]],
        ['1.20e-2', [2, 0, '3', [-1, '3']]],
        ['7.500e-3', [0, 2, '3', [-1, '4']]],
        ['1.200e+100000000000000000000', [2, 0, '3', [1, '99999999999999999999']]],
        ['1200e-100000000000000000000', [2, 0, '3', [-1, '99999999999999999998']]],
    ] as [$input, $expected]) {
        $normalized = NumericValueComparator::normalize($input);
        if ($normalized === null) {
            throw new \RuntimeException("Expected valid decimal $input");
        }
        yield [NumericValueComparator::prepareDivisor($normalized), $expected, "exact divisor factors/$input"];
    }
    // Known rational quotients distinguish a lost decimal shift from
    // a wrong factor count in the prepared divisibility path.
    foreach ([
        ['120', '3e2', false], ['120', '6e2', true],
        ['7500', '3e4', true], ['7500', '3e3', false],
        ['0.0120', '3e-2', false], ['0.0120', '6e-2', true],
        ['0.007500', '3e-2', true], ['0.007500', '3e-3', false],
        ['1200e-100000000000000000000', '3e-99999999999999999997', false],
        ['1200e-100000000000000000000', '6e-99999999999999999997', true],
    ] as [$divisor, $value, $expected]) {
        yield [NumericComparator::isMultipleOf($value, $divisor), $expected, "decimal divisor scale/$divisor/$value"];
    }
}
