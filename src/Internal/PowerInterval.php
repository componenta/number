<?php

declare(strict_types=1);

namespace Componenta\Number\Internal;

/**
 * Directed dyadic enclosure of a positive base to an unsigned integer
 * exponent divided by a power of two. The calculation never narrows
 * exponent bits to the native integer width.
 *
 * @internal
 * @phpstan-import-type Dyadic from DyadicArithmetic
 * @phpstan-type OrderedBound array{non-empty-string, int}
 */
final class PowerInterval
{
    private function __construct() {}

    /**
     * @param Dyadic $base Positive dyadic with at most precision significant bits.
     * @param non-empty-string $exponent Canonical unsigned binary integer.
     * @param int<0, max> $rootSteps
     * @param positive-int $precision
     * @param positive-int $limit Conservative binary range cutoff.
     * @return array{Dyadic, Dyadic}|-1|1
     *     A closed interval enclosing the exact value, or +1 proving that
     *     the value is at least 2^limit, or -1 proving it is below 2^(1-limit).
     */
    public static function calculate(array $base, string $exponent, int $rootSteps, int $precision, int $limit): array|int
    {
        $lower = $upper = DyadicArithmetic::ONE;
        if ($exponent === '0') {
            return [$lower, $upper];
        }

        if ($base[1] === '1') {
            $exact = self::tryPowerOfTwo($base[2], $exponent, $rootSteps, $limit, $precision === 1);
            if ($exact !== null) {
                return $exact;
            }
        } elseif ($precision === 1 && strlen($base[1]) > 1 && rtrim($base[1], '0') === '1') {
            return self::oneBitPowerWithTrailingZeros($base[2], strlen($base[1]) - 1, $exponent, $rootSteps, $limit);
        }

        [$lowFactor, $highFactor] = self::rootFactors($base, $rootSteps, $precision);

        // Consume the actual magnitude from its least significant bit.
        // In a canonical nonzero coefficient the highest bit is always one.
        for ($position = strlen($exponent) - 1; ; --$position) {
            if ($exponent[$position] === '1') {
                if (!self::nativeProductFits($lower, $lowFactor) || !self::nativeProductFits($upper, $highFactor)) {
                    return self::refine($base, $exponent, $rootSteps, $precision, $limit);
                }
                $lower = DyadicArithmetic::productBound($lower, $lowFactor, $precision, false);
                $upper = DyadicArithmetic::productBound($upper, $highFactor, $precision, true);
            }
            if ($position === 0) {
                break;
            }

            if (!self::nativeProductFits($lowFactor, $lowFactor) || !self::nativeProductFits($highFactor, $highFactor)) {
                return self::refine($base, $exponent, $rootSteps, $precision, $limit);
            }
            $lowFactor = DyadicArithmetic::productBound($lowFactor, $lowFactor, $precision, false);
            $highFactor = DyadicArithmetic::productBound($highFactor, $highFactor, $precision, true);

            // At least the highest remaining bit is set. Powers of a
            // positive base all move away from one in the same direction.
            // These certificates therefore also bound the final product.
            $certificate = self::nativeCertificate($lowFactor, $highFactor, $limit);
            if ($certificate !== null) {
                return $certificate;
            }
        }

        return [$lower, $upper];
    }

    /**
     * @param Dyadic $base
     * @param int<0, max> $rootSteps
     * @param positive-int $precision
     * @return array{Dyadic, Dyadic}
     */
    private static function rootFactors(array $base, int $rootSteps, int $precision): array
    {
        $lower = $upper = $base;
        if ($rootSteps > 0 && strlen($base[1]) > $precision) {
            // Trailing zeros may add native scale before the first root.
            // Halve the combined scale without forming that sum.
            [, $bits, $scale] = $base;
            $significand = rtrim($bits, '0');
            if ($significand === '') {
                throw new \LogicException('Expected a positive root significand.');
            }
            $zeros = strlen($bits) - strlen($significand);
            $half = ($scale >> 1) + ($zeros >> 1) + ($scale & $zeros & 1);
            $radicand = [1, $significand, ($scale ^ $zeros) & 1];
            $lower = DyadicArithmetic::rootBound($radicand, $precision, false);
            $upper = DyadicArithmetic::rootBound($radicand, $precision, true);
            $lower[2] += $half;
            $upper[2] += $half;
            --$rootSteps;
        }
        for ($step = 0; $step < $rootSteps; ++$step) {
            $lower = DyadicArithmetic::rootBound($lower, $precision, false);
            $upper = DyadicArithmetic::rootBound($upper, $precision, true);
        }
        return [$lower, $upper];
    }

    /** @param Dyadic $a
     * @param Dyadic $b */
    private static function nativeProductFits(array $a, array $b): bool
    {
        [, $left, $leftScale] = $a;
        [, $right, $rightScale] = $b;
        if (($rightScale < 0 && $leftScale < PHP_INT_MIN - $rightScale)
            || ($rightScale > 0 && $leftScale > PHP_INT_MAX - $rightScale)) {
            return false;
        }
        // The unrounded coefficient length bounds the increase from
        // truncation and normalization, including an upward carry.
        $leftLength = strlen($left);
        $rightLength = strlen($right);
        return $leftLength <= PHP_INT_MAX - $rightLength
            && $leftScale + $rightScale <= PHP_INT_MAX - ($leftLength + $rightLength);
    }

    /**
     * @param Dyadic $lower
     * @param Dyadic $upper
     * @param positive-int $limit
     * @return -1|1|null
     */
    private static function nativeCertificate(array $lower, array $upper, int $limit): ?int
    {
        if ($lower[2] >= $limit - (strlen($lower[1]) - 1)) {
            return 1;
        }
        return $upper[2] <= -$limit && strlen($upper[1]) - 1 <= -$limit - $upper[2] ? -1 : null;
    }

    /**
     * With r = 1 + 2^(1-q), two directed roundings cost at most r^2
     * in U/L and a square root halves the previous logarithmic width.
     * Unrolling the multiplication tree bounds U/L by r^(6*n)
     * < exp(3/8) < 3/2 for q >= bitLength(n)+5. This also applies
     * to the intermediate factors and partial products.
     *
     * @param Dyadic $base
     * @param non-empty-string $exponent
     * @param int<0, max> $rootSteps
     * @param positive-int $precision
     * @param positive-int $limit
     * @return array{Dyadic, Dyadic}|-1|1
     */
    private static function refine(array $base, string $exponent, int $rootSteps, int $precision, int $limit): array|int
    {
        $q = max($precision, strlen($exponent) + 5);
        [$lower, $upper] = self::rootFactors($base, $rootSteps, $q);
        $certificate = self::nativeCertificate($lower, $upper, $limit);
        if ($certificate !== null) {
            return $certificate;
        }

        // Without a certificate and with U/L < 3/2, both binary orders
        // are in [-limit, limit]. The scales themselves can be below MIN.
        $factor = [
            [$lower[1], $lower[2] + (strlen($lower[1]) - 1)],
            [$upper[1], $upper[2] + (strlen($upper[1]) - 1)],
        ];
        $bounds = [['1', 0], ['1', 0]];

        for ($position = strlen($exponent) - 1; ; --$position) {
            if ($exponent[$position] === '1') {
                $next = self::multiplyIntervals($bounds, $factor, $q, $limit);
                if (is_int($next)) {
                    return $next;
                }
                $bounds = $next;
            }
            if ($position === 0) {
                break;
            }

            $next = self::multiplyIntervals($factor, $factor, $q, $limit);
            if (is_int($next)) {
                return $next;
            }
            $factor = $next;
        }

        // The upper is below (3/2)*2^MAX, a representable endpoint
        // at precision >= 2. Neither endpoint can fall below 2^MIN.
        return [
            self::nativeBound($bounds[0], $precision, false),
            self::nativeBound($bounds[1], $precision, true),
        ];
    }

    /**
     * @param array{OrderedBound, OrderedBound} $a
     * @param array{OrderedBound, OrderedBound} $b
     * @param positive-int $precision
     * @param positive-int $limit
     * @return array{OrderedBound, OrderedBound}|-1|1
     */
    private static function multiplyIntervals(array $a, array $b, int $precision, int $limit): array|int
    {
        $lower = self::multiplyBound($a[0], $b[0], $precision, false);
        if ($lower === 1 || (is_array($lower) && $lower[1] >= $limit)) {
            return 1;
        }
        $upper = self::multiplyBound($a[1], $b[1], $precision, true);
        if ($upper === -1 || (is_array($upper) && $upper[1] <= -$limit)) {
            return -1;
        }
        if (!is_array($lower) || !is_array($upper)) {
            throw new \LogicException('Uncertified refined orders must fit the native range.');
        }
        return [$lower, $upper];
    }

    /**
     * Multiply the significands with local scales. The order correction
     * is in [0, 2] since the normalized product lies in [1, 4].
     * Detect an out-of-range order before it can promote to float.
     *
     * @param OrderedBound $a
     * @param OrderedBound $b
     * @param positive-int $precision
     * @return OrderedBound|-1|1 A bound or the direction of native order overflow.
     */
    private static function multiplyBound(array $a, array $b, int $precision, bool $upward): array|int
    {
        [$left, $leftOrder] = $a;
        [$right, $rightOrder] = $b;
        [, $bits, $adjustment] = DyadicArithmetic::productBound([1, $left, 0], [1, $right, 0], $precision, $upward);
        $correction = ($adjustment - (strlen($left) - 1)) + (strlen($bits) - strlen($right));

        // Apply the nonnegative correction first on a side where it
        // cannot overflow, so it can also recover a low order sum.
        if ($rightOrder <= 0) {
            $rightOrder += $correction;
        } else {
            if ($leftOrder > PHP_INT_MAX - $correction) {
                return 1;
            }
            $leftOrder += $correction;
        }
        if ($rightOrder > 0 && $leftOrder > PHP_INT_MAX - $rightOrder) {
            return 1;
        }
        if ($rightOrder < 0 && $leftOrder < PHP_INT_MIN - $rightOrder) {
            return -1;
        }
        return [$bits, $leftOrder + $rightOrder];
    }

    /**
     * Round once to the intersection of the precision and native grids.
     *
     * @param OrderedBound $bound
     * @param positive-int $precision
     * @return Dyadic
     */
    private static function nativeBound(array $bound, int $precision, bool $upward): array
    {
        [$bits, $order] = $bound;
        $length = strlen($bits);
        $keep = min($length, $precision);
        if ($order < PHP_INT_MIN + ($keep - 1)) {
            $keep = $order - PHP_INT_MIN + 1;
        }
        $scale = $order - ($keep - 1);
        if ($keep < $length) {
            $increment = $upward && strspn($bits, '0', $keep) !== $length - $keep;
            $bits = substr($bits, 0, $keep);
            if ($increment) {
                $bits = UnsignedBinary::add($bits, '1');
            }
        }
        $trimmed = rtrim($bits, '0');
        if ($trimmed === '') {
            throw new \LogicException('Expected a positive native significand.');
        }
        return [1, $trimmed, $scale + (strlen($bits) - strlen($trimmed))];
    }

    /**
     * If the final order is integral, the result is an exact power of two.
     * Bound the exponent magnitude before any native conversion or
     * multiplication. For a negative order, e <= -limit is exactly
     * the strict cutoff 2^e < 2^(1-limit).
     *
     * @param non-empty-string $exponent Positive canonical binary integer.
     * @param int<0, max> $rootSteps
     * @param positive-int $limit
     * @return array{Dyadic, Dyadic}|-1|1|null Null if the final order is fractional and precision exceeds one.
     */
    private static function tryPowerOfTwo(int $order, string $exponent, int $rootSteps, int $limit, bool $oneBit): array|int|null
    {
        if ($order === 0) {
            return [DyadicArithmetic::ONE, DyadicArithmetic::ONE];
        }
        while ($rootSteps > 0 && $order % 2 === 0) {
            $order = intdiv($order, 2);
            --$rootSteps;
        }
        if ($rootSteps > 0) {
            // Cancel any remaining root steps against trailing zero
            // bits of the unsigned exponent, not against a native cast.
            $length = strlen($exponent);
            if ($rootSteps >= $length || strspn($exponent, '0', $length - $rootSteps) !== $rootSteps) {
                return $oneBit ? self::oneBitPower(UnsignedBinary::trim(decbin(abs($order))), $order < 0, $exponent, $rootSteps, $limit) : null;
            }
            $exponent = substr($exponent, 0, $length - $rootSteps);
        }

        // The unsigned exponent is at least one. These checks also
        // avoid taking the absolute value of PHP_INT_MIN.
        if ($order >= $limit) {
            return 1;
        }
        if ($order <= -$limit) {
            return -1;
        }
        $maximum = intdiv($limit - 1, abs($order));
        if (UnsignedBinary::compare($exponent, decbin($maximum)) > 0) {
            return $order < 0 ? -1 : 1;
        }

        $value = [1, '1', $order * (int) bindec($exponent)];
        return [$value, $value];
    }

    /**
     * @param positive-int $zeros
     * @param non-empty-string $exponent
     * @param int<0, max> $rootSteps
     * @param positive-int $limit
     * @return array{Dyadic, Dyadic}|-1|1
     */
    private static function oneBitPowerWithTrailingZeros(int $scale, int $zeros, string $exponent, int $rootSteps, int $limit): array|int
    {
        if ($scale >= 0) {
            $magnitude = UnsignedBinary::add(decbin($scale), decbin($zeros));
            return self::oneBitPower($magnitude, false, $exponent, $rootSteps, $limit);
        }
        $order = $scale + $zeros;
        return self::oneBitPower(UnsignedBinary::trim(decbin(abs($order))), $order < 0, $exponent, $rootSteps, $limit);
    }

    /**
     * Round the signed rational order to its neighboring integers.
     *
     * @param non-empty-string $magnitude
     * @param non-empty-string $exponent
     * @param int<0, max> $rootSteps
     * @param positive-int $limit
     * @return array{Dyadic, Dyadic}|-1|1
     */
    private static function oneBitPower(string $magnitude, bool $negative, string $exponent, int $rootSteps, int $limit): array|int
    {
        if ($magnitude === '0') {
            return [DyadicArithmetic::ONE, DyadicArithmetic::ONE];
        }
        $numerator = UnsignedBinary::multiply($magnitude, $exponent);
        $cut = strlen($numerator) - $rootSteps;
        $floor = $cut <= 0 ? '0' : substr($numerator, 0, $cut);
        $ceil = $cut <= 0 || strspn($numerator, '0', $cut) !== $rootSteps
            ? UnsignedBinary::add($floor, '1') : $floor;

        if (UnsignedBinary::compare($negative ? $ceil : $floor, decbin($limit)) >= 0) {
            return $negative ? -1 : 1;
        }
        return [
            [1, '1', $negative ? -(int) bindec($ceil) : (int) bindec($floor)],
            [1, '1', $negative ? -(int) bindec($floor) : (int) bindec($ceil)],
        ];
    }
}
