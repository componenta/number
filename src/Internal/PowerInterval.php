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

        $lowFactor = $highFactor = $base;
        for ($step = 0; $step < $rootSteps; ++$step) {
            $lowFactor = DyadicArithmetic::rootBound($lowFactor, $precision, false);
            $highFactor = DyadicArithmetic::rootBound($highFactor, $precision, true);
        }

        // Consume the actual magnitude from its least significant bit.
        // In a canonical nonzero coefficient the highest bit is always one.
        for ($position = strlen($exponent) - 1; $position >= 0; --$position) {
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
}
