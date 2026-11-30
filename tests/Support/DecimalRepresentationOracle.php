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
