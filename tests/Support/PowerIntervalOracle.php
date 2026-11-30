<?php

declare(strict_types=1);

namespace Componenta\Number\Tests\Support;

use Componenta\Number\Internal\PowerInterval;

require_once __DIR__.'/DyadicOracle.php';

/**
 * Test-only exact ordering of positive dyadics. Align their integer
 * coefficients at a common binary exponent; do not call the production
 * comparison or rounding operations.
 */
function comparePositiveDyadics(array $a, array $b): int
{
    if ($a[0] !== 1 || $b[0] !== 1) {
        throw new \RuntimeException('Expected positive dyadic bounds.');
    }
    $scale = min($a[2], $b[2]);
    $left = $a[1] . str_repeat('0', $a[2] - $scale);
    $right = $b[1] . str_repeat('0', $b[2] - $scale);

    return (strlen($left) <=> strlen($right)) ?: (strcmp($left, $right) <=> 0);
}

/** @return \Generator<int, array{bool, bool, string}> */
function powerIntervalOracleCases(string $group): \Generator
{
    $fixture = json_decode(file_get_contents(__DIR__.'/../Fixtures/power-interval-oracle.json'), true, flags: JSON_THROW_ON_ERROR);
    foreach ($fixture[$group] as $index => $row) {
        $bounds = PowerInterval::calculate($row['base'], $row['exponent'], $row['roots'], $row['precision'], $row['limit']);
        $label = "$group/$index";
        if ($group === 'extreme') {
            yield [$bounds === $row['expected'], true, "$label range certificate"];
            continue;
        }

        yield [is_array($bounds), true, "$label finite enclosure"];
        if (!is_array($bounds)) {
            continue;
        }
        [$lower, $upper] = $bounds;
        $lower = canonicalDyadic($lower);
        $upper = canonicalDyadic($upper);
        yield [strlen($lower[1]) <= $row['precision'], true, "$label lower precision"];
        yield [strlen($upper[1]) <= $row['precision'], true, "$label upper precision"];

        // The exact, independently rounded grid endpoints bound every
        // valid p-bit enclosure. Also check a proven relative error budget.
        yield [comparePositiveDyadics($lower, $row['lowerMax']) <= 0, true, "$label lower encloses"];
        yield [comparePositiveDyadics($upper, $row['upperMin']) >= 0, true, "$label upper encloses"];
        yield [comparePositiveDyadics($lower, $row['lowerMin']) >= 0, true, "$label lower accuracy"];
        yield [comparePositiveDyadics($upper, $row['upperMax']) <= 0, true, "$label upper accuracy"];
        if ($row['exact']) {
            yield [$lower === $row['lowerMax'], true, "$label exact lower"];
            yield [$upper === $row['upperMin'], true, "$label exact upper"];
        }
    }
}

/** @return \Generator<int, array{bool, bool, string}> */
function powerRangeCertificateCases(): \Generator
{
    // The exact result is 2^(k*n); the base is 2^(k*2^roots).
    // For bounded exponents it is cheap to verify either an enclosure
    // or a sound range certificate, without requiring the implementation
    // to choose a particular early-return path.
    foreach ([0, 1, 2] as $roots) {
        foreach ([-3, -1, 1, 3] as $k) {
            foreach ([2, 3, 5, 16] as $n) {
                $exponent = $k * $n;
                foreach ([abs($exponent) - 1, abs($exponent), abs($exponent) + 1, abs($exponent) + 2] as $limit) {
                    $bounds = PowerInterval::calculate([1, '1', $k * (2 ** $roots)], decbin($n), $roots, 53, $limit);
                    $label = "range certificate/$k/$n/$roots/$limit";
                    if ($bounds === 1) {
                        yield [$exponent >= $limit, true, "$label upper range is sound"];
                    } elseif ($bounds === -1) {
                        yield [$exponent < 1 - $limit, true, "$label lower range is sound"];
                    } else {
                        yield [canonicalDyadic($bounds[0]) === [1, '1', $exponent], true, "$label exact lower"];
                        yield [canonicalDyadic($bounds[1]) === [1, '1', $exponent], true, "$label exact upper"];
                    }
                }
            }
        }
    }
}
