<?php

declare(strict_types=1);

namespace Componenta\Number\Tests\Support;

use Componenta\Number\Internal\DyadicArithmetic as D;

require_once __DIR__.'/DyadicOracle.php';

/** @return \Generator<int, array{mixed, mixed, string}> */
function dyadicZeroCases(): \Generator
{
    $zero = [0, '0', 0];
    foreach ([[1, '1', 0], [1, '101', -1074], [1, '11101', 1023]] as $i => $positive) {
        $negative = [-1, $positive[1], $positive[2]];
        foreach ([$positive, $negative] as $value) {
            yield [canonicalDyadic(D::product($zero, $value)), $zero, "zero product/$i"];
            yield [canonicalDyadic(D::product($value, $zero)), $zero, "reverse zero product/$i"];
            yield [canonicalDyadic(D::sum([$zero, $value, $zero])), canonicalDyadic($value), "zero identity/$i"];
            yield [roundedBits(D::quotient($zero, $positive)), '0000000000000000', "zero quotient/$i"];
        }

        // These are nonnegative magnitudes, as required by the kernel.
        yield [D::compareMagnitude($zero, $positive), -1, "zero magnitude/$i"];
        yield [D::compareMagnitude($positive, $zero), 1, "reverse zero magnitude/$i"];
    }
    yield [D::compareMagnitude($zero, $zero), 0, 'equal zero magnitudes'];
    yield [canonicalDyadic(D::product($zero, $zero)), $zero, 'zero squared'];
    // The default denominator represents one, not a rescaling of the
    // radicand. The exact square root of nine is three on every width.
    yield [roundedBits(D::squareRoot([1, '1001', 0])), '4008000000000000', 'default unit denominator'];
    // Check an actual division by the unit and an explicit non-unit
    // denominator independently: a consistently wrong identity must
    // not make the default-denominator shortcut appear correct.
    yield [roundedBits(D::quotient([1, '1001', 0], D::ONE)), '4022000000000000', 'divide nine by one'];
    yield [roundedBits(D::squareRoot([1, '1001', 1], [1, '1', 1])), '4008000000000000', 'square root of eighteen over two'];
    // The denominator is the exact square of the smallest positive binary64.
    yield [roundedBits(D::squareRoot(D::ZERO, [1, '1', -2148])), '0000000000000000', 'zero root with a subnormal scale'];
    yield [D::decompose(0), $zero, 'zero decomposition'];
}

/** @return \Generator<int, array{mixed, mixed, string}> */
function dyadicBoundaryCases(string $group): \Generator
{
    $fixture = json_decode(
        file_get_contents(__DIR__.'/../Fixtures/dyadic-boundary-oracle.json'),
        true,
        flags: JSON_THROW_ON_ERROR,
    );

    if ($group === 'ratio') {
        // Exact represented ratios around overflow and the subnormal midpoint.
        $fixture['ratio'][] = [[1, '101', 1023], [1, '11', 0], '7feaaaaaaaaaaaab', 'finite top exponent'];
        $fixture['ratio'][] = [[-1, '111', 1023], [1, '11', 0], 'fff0000000000000', 'negative overflow'];
        $fixture['ratio'][] = [[1, '1', -1076], D::ONE, '0000000000000000', 'positive quarter-subnormal'];
        $fixture['ratio'][] = [[-1, '1', -1076], D::ONE, '8000000000000000', 'negative quarter-subnormal'];
        $fixture['ratio'][] = [[-1, '111', -1077], D::ONE, '8000000000000001', 'negative above halfway'];
    }

    if ($group === 'rootBound') {
        // For each odd exponent 2h+1 the root is sqrt(10) * 2^h.
        // At eight bits, 202^2 < 10 * 64^2 < 203^2 gives the two bounds.
        foreach ([PHP_INT_MAX - 100, PHP_INT_MIN + 1, PHP_INT_MIN + 991] as $exponent) {
            $half = intdiv($exponent - 1, 2);
            $value = [1, '101', $exponent];
            $fixture['rootBound'][] = [$value, 8, false, [1, '1100101', $half - 5]];
            $fixture['rootBound'][] = [$value, 8, true, [1, '11001011', $half - 6]];
        }

        // For the odd maximum, sqrt(18) is between 135/32 and 136/32.
        $halfMaximum = intdiv(PHP_INT_MAX - 1, 2);
        $maximum = [1, '1001', PHP_INT_MAX];
        $fixture['rootBound'][] = [$maximum, 8, false, [1, '10000111', $halfMaximum - 5]];
        $fixture['rootBound'][] = [$maximum, 8, true, [1, '10001', $halfMaximum - 2]];

        $minimum = [1, '1001', PHP_INT_MIN];
        $exactRoot = [1, '11', intdiv(PHP_INT_MIN, 2)];
        foreach ([false, true] as $upward) {
            $fixture['rootBound'][] = [$minimum, 8, $upward, $exactRoot];
        }
    }

    foreach ($fixture[$group] as $i => $row) {
        $label = "$group/$i";
        switch ($group) {
            case 'ratio':
                [$a, $b, $expected, $description] = $row;
                yield [roundedBits(D::quotient($a, $b)), $expected, "$label/$description"];
                break;
            case 'rootBound':
            case 'rootSeed':
                [$a, $precision, $upward, $expected] = $row;
                yield [D::rootBound($a, $precision, $upward), $expected, "$label/$precision"];
                break;
            case 'root':
                [$a, $b, $degree, $hints, $expected] = $row;
                yield [roundedBits(D::roundedRoot($a, $b, $degree, null)), $expected, "$label/no estimate"];
                foreach ($hints as $hint) {
                    $estimate = unpack('Evalue', hex2bin($hint))['value'];
                    yield [roundedBits(D::roundedRoot($a, $b, $degree, $estimate)), $expected, "$label/$hint"];
                }
                break;
            case 'rootEstimate':
                [$a, $b, $degree, $expected] = $row;
                // The exact result must be independent of missing,
                // invalid and deliberately inaccurate native estimates.
                foreach ([null, NAN, INF, -1.0, $i % 2 === 0 ? 0.0 : PHP_FLOAT_MAX] as $j => $estimate) {
                    yield [roundedBits(D::roundedRoot($a, $b, $degree, $estimate)), $expected, "$label/estimate/$j"];
                }
                break;
            default:
                throw new \LogicException("Unknown boundary oracle group: $group");
        }
    }
}
