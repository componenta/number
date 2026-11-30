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
            $exact = self::tryPowerOfTwo($base[2], $exponent, $rootSteps, $limit);
            if ($exact !== null) {
                return $exact;
            }
        }

        $lowFactor = $highFactor = $base;
        for ($step = 0; $step < $rootSteps; ++$step) {
            $lowFactor = DyadicArithmetic::rootBound($lowFactor, $precision, false);
            $highFactor = DyadicArithmetic::rootBound($highFactor, $precision, true);
        }

        // Consume the actual magnitude from its least significant bit.
        // In a canonical nonzero coefficient the highest bit is always one.
        for ($position = strlen($exponent) - 1; ; --$position) {
            if ($exponent[$position] === '1') {
                $lower = DyadicArithmetic::productBound($lower, $lowFactor, $precision, false);
                $upper = DyadicArithmetic::productBound($upper, $highFactor, $precision, true);
            }
            if ($position === 0) {
                break;
            }

            $lowFactor = DyadicArithmetic::productBound($lowFactor, $lowFactor, $precision, false);
            $highFactor = DyadicArithmetic::productBound($highFactor, $highFactor, $precision, true);

            // At least the highest remaining bit is set. Powers of a
            // positive base all move away from one in the same direction.
            // These certificates therefore also bound the final product.
            if (strlen($lowFactor[1]) - 1 + $lowFactor[2] >= $limit) {
                return 1;
            }
            if (strlen($highFactor[1]) - 1 + $highFactor[2] <= -$limit) {
                return -1;
            }
        }

        return [$lower, $upper];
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
     * @return array{Dyadic, Dyadic}|-1|1|null Null if the final order is fractional.
     */
    private static function tryPowerOfTwo(int $order, string $exponent, int $rootSteps, int $limit): array|int|null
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
                return null;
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
}
