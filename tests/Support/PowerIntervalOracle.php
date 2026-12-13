<?php

declare(strict_types=1);

namespace Componenta\Number\Tests\Support;

use Componenta\Number\Internal\PowerInterval;

require_once __DIR__.'/DyadicOracle.php';

/**
 * Test-only exact ordering of positive dyadics. Compare exponent and
 * coefficient length differences before aligning equal-order coefficients.
 */
function comparePositiveDyadics(array $a, array $b): int
{
    foreach ([$a, $b] as $bound) {
        if (count($bound) !== 3 || !array_is_list($bound) || $bound[0] !== 1
            || !is_string($bound[1]) || preg_match('/\A1[01]*\z/', $bound[1]) !== 1
            || !is_int($bound[2])) {
            throw new \RuntimeException('Expected a positive dyadic with a valid coefficient and native scale.');
        }
    }
    $scaleDifference = $a[2] - $b[2];
    if (!is_int($scaleDifference)) {
        return $a[2] <=> $b[2];
    }
    $leftLength = strlen($a[1]);
    $rightLength = strlen($b[1]);
    $order = $scaleDifference <=> ($rightLength - $leftLength);
    if ($order !== 0) {
        return $order;
    }

    $length = max($leftLength, $rightLength);
    return strcmp(str_pad($a[1], $length, '0'), str_pad($b[1], $length, '0')) <=> 0;
}

/**
 * Preserve each original assertion in the ordinary suite. Replay counts
 * one completed input, irrespective of how many valid enclosure or
 * certificate assertions its outcome requires. A mismatch retains its
 * original label and values; an empty input is never a successful check.
 *
 * @param iterable<array{mixed, mixed, string}> $checks
 * @return \Generator<int, array{mixed, mixed, string}>
 */
function powerIntervalInputResults(iterable $checks, bool $oneCheckPerInput, string $label): \Generator
{
    if (!$oneCheckPerInput) {
        yield from $checks;
        return;
    }

    $observed = false;
    foreach ($checks as [$actual, $required, $detail]) {
        $observed = true;
        if ($actual !== $required) {
            yield [$actual, $required, $detail];
            return;
        }
    }
    if (!$observed) {
        throw new \LogicException('Empty power interval observation: ' . $label);
    }

    yield [true, true, $label];
}

/** @return \Generator<int, array{mixed, mixed, string}> */
function powerIntervalContractCases(bool $oneCheckPerInput = false): \Generator
{
    foreach (['normal', 'extreme', 'range', 'highPrecision'] as $group) {
        yield from powerIntervalOracleCases($group, $oneCheckPerInput);
    }
    yield from powerRangeCertificateCases($oneCheckPerInput);
    yield from exactPowerOfTwoCases($oneCheckPerInput);
    yield from nativeScalePowerIntervalCases($oneCheckPerInput);
}

/** @return \Generator<int, array{mixed, mixed, string}> */
function powerIntervalOracleCases(string $group, bool $oneCheckPerInput = false): \Generator
{
    $fixture = json_decode(file_get_contents(__DIR__.'/../Fixtures/power-interval-oracle.json'), true, flags: JSON_THROW_ON_ERROR);
    foreach ($fixture[$group] as $index => $row) {
        $bounds = PowerInterval::calculate($row['base'], $row['exponent'], $row['roots'], $row['precision'], $row['limit']);
        $label = "$group/$index";
        yield from powerIntervalInputResults(powerIntervalFixtureChecks($bounds, $row, $group, $label), $oneCheckPerInput, $label);
    }
}

/** @return \Generator<int, array{bool, bool, string}> */
function powerIntervalFixtureChecks(array|int $bounds, array $row, string $group, string $label): \Generator
{
    if ($group === 'extreme') {
        yield [$bounds === $row['expected'], true, "$label range certificate"];
        return;
    }

    if ($group === 'range' && is_int($bounds)) {
        yield [$bounds === $row['certificate'], true, "$label sound range certificate"];
        return;
    }
    yield [is_array($bounds), true, "$label finite enclosure"];
    if (!is_array($bounds)) {
        return;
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

/** @return \Generator<int, array{bool, bool, string}> */
function powerRangeCertificateCases(bool $oneCheckPerInput = false): \Generator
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
                    yield from powerIntervalInputResults(powerRangeCertificateChecks($bounds, $exponent, $limit, $label), $oneCheckPerInput, $label);
                }
            }
        }
    }
}

/** @return \Generator<int, array{bool, bool, string}> */
function powerRangeCertificateChecks(array|int $bounds, int $exponent, int $limit, string $label): \Generator
{
    if ($bounds === 1) {
        yield [$exponent >= $limit, true, "$label upper range is sound"];
    } elseif ($bounds === -1) {
        yield [$exponent < 1 - $limit, true, "$label lower range is sound"];
    } else {
        yield [canonicalDyadic($bounds[0]) === [1, '1', $exponent], true, "$label exact lower"];
        yield [canonicalDyadic($bounds[1]) === [1, '1', $exponent], true, "$label exact upper"];
    }
}

/** @return \Generator<int, array{mixed, mixed, string}> */
function exactPowerOfTwoCases(bool $oneCheckPerInput = false): \Generator
{
    $fixture = json_decode(file_get_contents(__DIR__.'/../Fixtures/power-interval-oracle.json'), true, flags: JSON_THROW_ON_ERROR);
    foreach ($fixture['powerOfTwo'] as $index => $row) {
        $bounds = PowerInterval::calculate($row['base'], $row['exponent'], $row['roots'], $row['precision'], $row['limit']);
        $label = "exact power of two/$index";
        yield from powerIntervalInputResults(exactPowerOfTwoFixtureChecks($bounds, $row, $label), $oneCheckPerInput, $label);
    }

    // Orders at both actual native limits. Check before taking an
    // absolute value or multiplying; PHP_INT_MIN has no positive int
    // counterpart. These cases are exact, not precision approximations.
    foreach ([PHP_INT_MIN, PHP_INT_MAX] as $order) {
        $expected = $order < 0 ? -1 : 1;
        yield [PowerInterval::calculate([1, '1', $order], '1', 0, 128, PHP_INT_MAX), $expected, "native order limit/$order"];
    }
    $halfMinimum = intdiv(PHP_INT_MIN, 2);
    $expected = [1, '1', $halfMinimum];
    yield [PowerInterval::calculate([1, '1', PHP_INT_MIN], '1', 1, 128, PHP_INT_MAX), [$expected, $expected], 'native minimum with exact square root'];

    // Bounds for 2^(3/2), 2^(-3/2), 2^(1/4) and 2^(-1/4),
    // computed by independent integer powers on the 8-bit output grid.
    // The tight grid neighbors below have squares/fourth powers on
    // opposite sides of the exact radicand. The returned interval may
    // be wider, but must contain both neighbors and remain informative.
    foreach ([
        [[1, '1', 1], '11', 1, [1, '10110101', -6], [1, '1011011', -5], [1, '1011', -2], [1, '11', 0]],
        [[1, '1', -1], '11', 1, [1, '10110101', -9], [1, '1011011', -8], [1, '1011', -5], [1, '11', -3]],
        [[1, '1', 1], '1', 2, [1, '10011', -4], [1, '10011001', -7], [1, '1001', -3], [1, '101', -2]],
        [[1, '1', -1], '1', 2, [1, '11010111', -8], [1, '11011', -5], [1, '11', -2], [1, '111', -3]],
    ] as $index => [$base, $exponent, $roots, $lowerMax, $upperMin, $lowerMin, $upperMax]) {
        $bounds = PowerInterval::calculate($base, $exponent, $roots, 8, 2048);
        $label = "fractional binary order/$index";
        $checks = fractionalPowerOfTwoChecks($bounds, $lowerMax, $upperMin, $lowerMin, $upperMax, $label);
        yield from powerIntervalInputResults($checks, $oneCheckPerInput, $label);
    }
}

/** @return \Generator<int, array{mixed, mixed, string}> */
function exactPowerOfTwoFixtureChecks(array|int $bounds, array $row, string $label): \Generator
{
    if (is_int($bounds)) {
        // A certificate may replace a finite interval only on its
        // mathematically valid side of the strict cutoff.
        yield [$bounds, $row['certificate'], "$label certificate"];
    } else {
        yield [$row['order'] !== null, true, "$label representable order"];
        if ($row['order'] !== null) {
            $expected = [1, '1', $row['order']];
            yield [canonicalDyadic($bounds[0]), $expected, "$label exact lower"];
            yield [canonicalDyadic($bounds[1]), $expected, "$label exact upper"];
        }
    }
}

/** @return \Generator<int, array{bool, bool, string}> */
function fractionalPowerOfTwoChecks(array|int $bounds, array $lowerMax, array $upperMin, array $lowerMin, array $upperMax, string $label): \Generator
{
    yield [is_array($bounds), true, "$label enclosure"];
    if (is_array($bounds)) {
        yield [comparePositiveDyadics($bounds[0], $lowerMax) <= 0, true, "$label lower encloses"];
        yield [comparePositiveDyadics($bounds[1], $upperMin) >= 0, true, "$label upper encloses"];
        yield [comparePositiveDyadics($bounds[0], $lowerMin) >= 0, true, "$label lower accuracy"];
        yield [comparePositiveDyadics($bounds[1], $upperMax) <= 0, true, "$label upper accuracy"];
    }
}

/** @return \Generator<int, array{mixed, mixed, string}> */
function nativeScalePowerIntervalCases(bool $oneCheckPerInput = false): \Generator
{
    $width = PHP_INT_SIZE * 8;
    $minimum = PHP_INT_MIN;
    $maximum = PHP_INT_MAX;
    $lowerCutoff = $minimum + 2;
    $halfMaximum = $maximum >> 1;
    $cases = [
        // Trailing zeros do not request a square root: this input is exactly 6.
        'unnormalized significand without a root' => [
            [1, '110', 0], '1', 0, 2,
            [[1, '11', 1], [1, '11', 1]],
        ],
        // Its square is exactly 2^(MIN+2), equal to the strict lower cutoff.
        'unnormalized square equal to the strict lower cutoff' => [
            [1, '100', intdiv($minimum, 2) - 1], '10', 0, 3,
            [[1, '1', $lowerCutoff], [1, '1', $lowerCutoff]],
        ],
        // The square is (9/16) * 2^MIN, below every positive native dyadic.
        'square below the smallest positive native dyadic' => [
            [1, '11', intdiv($minimum, 2) - 2], '10', 0, 2, -1,
        ],
        // On both widths MIN has remainder -2 modulo 3. The exact
        // cube is (343/16) * 2^MIN, between 20 and 24 times 2^MIN.
        'cube requiring one-sided scale protection' => [
            [1, '111', intdiv($minimum, 3) - 2], '11', 0, 3,
            [[1, '101', $minimum + 2], [1, '11', $minimum + 3]],
        ],
        // The exact cube is (343/2) * 2^MIN, between adjacent native
        // grid points. The refined significands must round outward.
        'cube between adjacent points of the minimum-scale grid' => [
            [1, '111', intdiv($minimum, 3) - 1], '11', 0, 8,
            [[1, '10101011', $minimum], [1, '101011', $minimum + 2]],
        ],
        // The exact power is 3 * 2^(MAX-1), representable even though
        // it also meets the high cutoff.
        'native upper endpoint at the high cutoff' => [
            [1, '11', $maximum - 1], '1', 0, 2,
            [[1, '11', $maximum - 1], [1, '11', $maximum - 1], 1],
        ],
        // Squaring the directed roots must enclose 3 * 2^(MAX-2),
        // which lies strictly below the high cutoff.
        'refined square after a root just below the high cutoff' => [
            [1, '11', $maximum - 2], '10', 1, 8,
            [[1, '11', $maximum - 2], [1, '11', $maximum - 2]],
        ],
        // The exact order is -1/2, between the adjacent one-bit orders.
        'one-bit non-normalized reciprocal root' => [
            [1, '10', -2], '1', 1, 1,
            [[1, '1', -1], [1, '1', 0]],
        ],
        // The initially negative scale cancels the trailing zero.
        'one-bit non-normalized unit base' => [
            [1, '10', -1], '11', 3, 1,
            [[1, '1', 0], [1, '1', 0]],
        ],
        // Square-rooting and squaring preserves the base. Both a valid
        // lower certificate and a finite enclosure are possible here.
        'square after a root below the strict cutoff' => [
            [1, '11', $minimum], '10', 1, 2,
            [[1, '11', $minimum], [1, '11', $minimum], -1],
        ],
        'square after a root above the strict cutoff' => [
            [1, '1111', $minimum + 1], '10', 1, 4,
            [[1, '1111', $minimum + 1], [1, '1111', $minimum + 1]],
        ],
        // Two square roots followed by a fourth power enclose the base,
        // even when an intermediate endpoint needs the minimum-scale grid.
        'fourth power after two roots near minimum scale' => [
            [1, '11', $minimum + 5], '100', 2, 8,
            [[1, '11', $minimum + 5], [1, '11', $minimum + 5]],
        ],
        // The fourth power of the root is the exact square of the base.
        'fourth power after a root encloses the exact square' => [
            [1, '101', intdiv($minimum, 2) + 2], '100', 1, 7,
            [[1, '11001', $minimum + 4], [1, '11001', $minimum + 4]],
        ],
        // MAX is 1 modulo 3 on both native widths. The cube is
        // 27 * 2^(MAX-4), so a high certificate is also valid.
        'cube above the high cutoff with native input scales' => [
            [1, '11', intdiv($maximum, 3) - 1], '11', 0, 2,
            [[1, '11011', $maximum - 4], [1, '11011', $maximum - 4], 1],
        ],
        // The unnormalized base is exactly 2^MAX. Three successive
        // roots followed by the eighth power return that same value.
        // Either a sound upper-range certificate or an outward interval
        // enclosing 2^MAX satisfies the contract.
        'eighth power after three roots at maximum order' => [
            [1, '100', $maximum - 2], '1000', 3, 8,
            [[1, '1', $maximum], [1, '1', $maximum], 1],
        ],
        // The same base raised to 15/4 lies beyond every finite five-bit
        // native-scale enclosure: its order is (15/4)*MAX.
        'fractional power beyond maximum native order after roots' => [
            [1, '100', $maximum - 2], '1111', 2, 5, 1,
        ],
        // The exact value is the base, which is below 2^MAX.
        'fourth power after two roots near maximum scale' => [
            [1, '11', $maximum - 2], '100', 2, 2,
            [[1, '11', $maximum - 2], [1, '11', $maximum - 2]],
        ],
        'finite dyadic input just below the high cutoff' => [
            [1, '11', $maximum - 2], '1', 0, 2,
            [[1, '11', $maximum - 2], [1, '11', $maximum - 2]],
        ],
        // The square is 9 * 2^(MAX-5), below the high cutoff.
        'square below the high cutoff with a one-bit lower bound' => [
            [1, '11', $halfMaximum - 2], '10', 0, 2,
            [[1, '1001', $maximum - 5], [1, '1001', $maximum - 5]],
        ],
        // The trailing zero contributes one to the order. Repeated
        // roots put the final order strictly between -2 and -1.
        'one-bit reciprocal after roots at native minimum scale' => [
            [1, '10', $minimum], '1', $width - 2, 1,
            [[1, '1', -2], [1, '1', -1]],
        ],
        'one-bit unnormalized base equal to the strict lower cutoff' => [
            [1, '10', $minimum + 1], '1', 0, 1,
            [[1, '1', $lowerCutoff], [1, '1', $lowerCutoff]],
        ],
        // The exact square is (81/16) * 2^MIN. Its nearest native
        // endpoints are 5 * 2^MIN and 6 * 2^MIN.
        'square above the strict lower cutoff' => [
            [1, '1001', intdiv($minimum, 2) - 2], '10', 0, 8,
            [[1, '101', $minimum], [1, '11', $minimum + 1]],
        ],
        // For n = 2^(width-1) + 4, (3/2)^2 > 2 and (3/2)^3 < 4.
        // Thus 2^(n/2) < (3/2)^n < 2^MAX on either native width.
        'outer rounding near the upper cutoff' => [
            [1, '11', -1], '1' . str_repeat('0', $width - 4) . '100', 0, 2,
            [[1, '1', $maximum], [1, '1', $halfMaximum + 3]],
        ],
        // Here (3/2)^7 > 16 and 4n/7 > MAX+2. Even the largest
        // two-bit native endpoint falls below the exact result.
        'power beyond every two-bit endpoint' => [
            [1, '11', -1], '1111' . str_repeat('0', $width - 4), 0, 2, 1,
        ],
        // sqrt(3 * 2^MAX) = sqrt(6) * 2^floor(MAX/2).
        'root of a base whose binary order exceeds native range' => [
            [1, '11', $maximum], '1', 1, 2,
            [[1, '1', $halfMaximum + 1], [1, '11', $halfMaximum]],
        ],
        // A trailing zero is allowed in a dyadic coefficient. This base
        // is exactly 2^(MAX+1); its square root has a native order.
        'one-bit root with a non-normalized binary coefficient' => [
            [1, '10', $maximum], '1', 1, 1,
            [[1, '1', $halfMaximum + 1], [1, '1', $halfMaximum + 1]],
        ],
        'one-bit overflowing order with a non-normalized binary coefficient' => [
            [1, '10', 0], decbin($maximum) . '0001', 4, 1, 1,
        ],
        // sqrt(24 * 2^MAX) = sqrt(48) * 2^floor(MAX/2), between 6 and 8.
        'two-bit root with trailing zeros near maximum scale' => [
            [1, '11000', $maximum], '1', 1, 2,
            [[1, '11', $halfMaximum + 1], [1, '1', $halfMaximum + 3]],
        ],
        // sqrt(24 * 2^MIN) = sqrt(24) * 2^(MIN/2), between 4 and 6.
        'two-bit root with trailing zeros near minimum scale' => [
            [1, '11000', $minimum], '1', 1, 2,
            [[1, '1', intdiv($minimum, 2) + 2], [1, '11', intdiv($minimum, 2) + 1]],
        ],
        // The one-bit upper grid ends at 2^MAX. Orders MAX +/- 1/16
        // straddle this endpoint, after four successive roots of two.
        'fractional order just below the largest one-bit endpoint' => [
            [1, '1', 1], decbin($maximum - 1) . '1111', 4, 1,
            [[1, '1', $maximum - 1], [1, '1', $maximum]],
        ],
        'fractional order above the largest one-bit endpoint' => [
            [1, '1', 1], decbin($maximum) . '0001', 4, 1, 1,
        ],
        // Taking reciprocal powers of two makes the comparison against
        // 2^(1-limit) strict, including exact equality at MIN + 2.
        'fractional order just above the lower cutoff' => [
            [1, '1', -1], decbin($maximum - 2) . '1111', 4, 1,
            [[1, '1', $lowerCutoff], [1, '1', $lowerCutoff + 1]],
        ],
        'binary order equal to the lower cutoff' => [
            [1, '1', -1], decbin($maximum - 1) . '0000', 4, 1,
            [[1, '1', $lowerCutoff], [1, '1', $lowerCutoff]],
        ],
        'fractional order just below the lower cutoff' => [
            [1, '1', -1], decbin($maximum - 1) . '0001', 4, 1,
            [[1, '1', $lowerCutoff - 1], [1, '1', $lowerCutoff], -1],
        ],
    ];

    foreach ($cases as $label => [$base, $exponent, $roots, $precision, $expected]) {
        $bounds = PowerInterval::calculate($base, $exponent, $roots, $precision, $maximum);
        yield from powerIntervalInputResults(nativeScalePowerIntervalChecks($bounds, $expected, $label), $oneCheckPerInput, $label);
    }
}

/** @return \Generator<int, array{mixed, mixed, string}> */
function nativeScalePowerIntervalChecks(array|int $bounds, array|int $expected, string $label): \Generator
{
    if (is_int($expected)) {
        yield [$bounds, $expected, $label . ' certificate'];
        return;
    }
    if (is_int($bounds) && isset($expected[2])) {
        yield [$bounds, $expected[2], $label . ' optional certificate'];
        return;
    }
    yield [is_array($bounds), true, $label . ' finite enclosure'];
    if (!is_array($bounds)) {
        return;
    }

    [$lower, $upper] = $bounds;
    $native = is_int($lower[2]) && is_int($upper[2]);
    yield [$native, true, $label . ' native endpoint scales'];
    if (!$native) {
        return;
    }
    yield [comparePositiveDyadics($lower, $expected[0]) <= 0, true, $label . ' lower bound'];
    yield [comparePositiveDyadics($upper, $expected[1]) >= 0, true, $label . ' upper bound'];
}
