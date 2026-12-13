<?php

declare(strict_types=1);

namespace Componenta\Number\Internal;

use Componenta\Number\Exception\InvalidNumberException;
use Componenta\Number\Exception\NumberDivisionByZeroException;
use Componenta\Number\Exception\NumberDomainException;
use Componenta\Number\NumericComparator;

/**
 * Bounded binary64 arithmetic for sensitive floating-point boundaries.
 *
 * Exact affine, distance and tolerance operations use input significands
 * of at most 53 bits (54 for a rounding midpoint) and bounded alignment.
 * Sensitive powers use directed significand intervals
 * with at most 1024 retained bits.
 * This is deliberately not a general-purpose arbitrary-precision API.
 *
 * @internal
 * @phpstan-import-type Dyadic from DyadicArithmetic
 */
final class Binary64Arithmetic
{
    private function __construct() {}

    /**
     * Round each term of start + i*step from an exact dyadic accumulator.
     * Only a proven exactly representable grid may use the previous term.
     * Only finite, validated, direction-compatible operands reach here.
     * @return \Generator<int, int|float>
     * @throws NumberDomainException
     */
    public static function floatingSequence(int|float $start, int|float $end, int|float $step): \Generator
    {
        $state = DyadicArithmetic::decompose($start);
        $increment = DyadicArithmetic::decompose($step);
        $value = $start;
        $ascending = $step > 0;
        $preferInteger = is_int($start) && is_int($step);
        $homogeneousFloat = is_float($start) && is_float($end) && is_float($step);
        $exactGrid = false;
        if ($homogeneousFloat) {
            // Every exact term is an integer multiple of 2^grid. All such
            // multiples with magnitude <= 2^(grid+53) fit binary64 exactly.
            // If both endpoints lie in this interval, every accepted term
            // is exact. The first step outside it is rounded just once and
            // cannot be fed back into a continuing in-range progression.
            $grid = $state[0] === 0 ? $increment[2] : min($state[2], $increment[2]);
            $bound = $grid >= 971 ? PHP_FLOAT_MAX : 2.0 ** ($grid + 53);
            $exactGrid = max(abs($start), abs($end)) <= $bound;
        }
        $order = $homogeneousFloat ? $value <=> $end : NumericComparator::compareNative($value, $end);

        while ($ascending ? $order <= 0 : $order >= 0) {
            yield $value;
            if ($order === 0) {
                return;
            }

            if ($exactGrid) {
                // Both operands and every in-range result are exact here.
                $next = $value + $step;
            } else {
                // The exact state retains low bits below the output ULP.
                $state = DyadicArithmetic::sum([$state, $increment]);
                $next = self::sequenceValue($state, $preferInteger);
            }
            if (!is_finite($next)) {
                return;
            }
            $advance = $homogeneousFloat ? $next <=> $value : NumericComparator::compareNative($next, $value);
            if ($ascending ? $advance <= 0 : $advance >= 0) {
                throw new NumberDomainException('Float step no longer advances the sequence.');
            }
            $value = $next;
            $order = $homogeneousFloat ? $value <=> $end : NumericComparator::compareNative($value, $end);
        }
    }

    /**
     * Preflight a bounded ascending progression without walking its terms.
     * Evaluate the first forbidden index exactly, using the same rounding
     * rule as iteration. An endpoint rounded at an earlier index may
     * legitimately terminate the progression before the limit.
     */
    public static function sequenceExceedsLimit(int|float $start, int|float $end, int|float $step, int $limit): bool
    {
        $origin = DyadicArithmetic::decompose($start);
        $increment = DyadicArithmetic::decompose($step);
        $forbidden = DyadicArithmetic::sum([
            $origin, DyadicArithmetic::product($increment, DyadicArithmetic::decompose($limit)),
        ]);
        if (is_int($start) && is_int($end) && is_int($step)) {
            // Compare exact integers before any potentially lossy rounding.
            return DyadicArithmetic::sum([
                $forbidden, DyadicArithmetic::negate(DyadicArithmetic::decompose($end)),
            ])[0] <= 0;
        }

        $preferInteger = is_int($start) && is_int($step);
        $next = self::sequenceValue($forbidden, $preferInteger);
        if (!is_finite($next) || NumericComparator::compareNative($next, $end) > 0) {
            return false;
        }
        $previous = $limit === 1 ? $start : self::sequenceValue(
            DyadicArithmetic::sum([$forbidden, DyadicArithmetic::negate($increment)]),
            $preferInteger,
        );

        return NumericComparator::compareNative($previous, $end) !== 0;
    }

    /** @param Dyadic $state */
    private static function sequenceValue(array $state, bool $preferInteger): int|float
    {
        if ($preferInteger) {
            $integer = DyadicArithmetic::tryIntegerQuotient($state, DyadicArithmetic::ONE);
            if ($integer !== null) {
                return $integer;
            }
        }

        return DyadicArithmetic::quotient($state, DyadicArithmetic::ONE);
    }

    /**
     * Scale a finite nonzero native operand by an exact decimal power.
     * The caller bounds |exponent| to 23..631. Each factor chunk is exactly
     * represented in binary64 (10^22 has a 52-bit odd coefficient).
     * Accumulation and the final numerator/denominator stay dyadic.
     */
    public static function scaleDecimalPower(int|float $value, int $exponent): float
    {
        $remaining = abs($exponent);
        $factor = DyadicArithmetic::ONE;
        while ($remaining > 0) {
            $chunk = min(22, $remaining);
            $factor = DyadicArithmetic::product($factor, DyadicArithmetic::decompose((float) ('1e' . $chunk)));
            $remaining -= $chunk;
        }

        $operand = DyadicArithmetic::decompose($value);
        return $exponent > 0
            ? DyadicArithmetic::quotient(DyadicArithmetic::product($operand, $factor), DyadicArithmetic::ONE)
            : DyadicArithmetic::quotient($operand, $factor);
    }

    /** Whether native integer-to-binary64 conversion would discard bits. */
    public static function losesIntegerPrecision(int|float $value): bool
    {
        if (!is_int($value)) {
            return false;
        }
        $converted = (float) $value;
        // Avoid an out-of-range cast for a rounded positive native maximum.
        return $converted >= -(float) PHP_INT_MIN || (int) $converted !== $value;
    }

    /** Finite native operands; at least one is a lossy native integer. */
    public static function addNative(int|float $a, int|float $b): float
    {
        return DyadicArithmetic::quotient(DyadicArithmetic::sum([DyadicArithmetic::decompose($a), DyadicArithmetic::decompose($b)]), DyadicArithmetic::ONE);
    }

    public static function subtractNative(int|float $a, int|float $b): float
    {
        return DyadicArithmetic::quotient(DyadicArithmetic::sum([DyadicArithmetic::decompose($a), DyadicArithmetic::negate(DyadicArithmetic::decompose($b))]), DyadicArithmetic::ONE);
    }

    public static function multiplyNative(int|float $a, int|float $b): float
    {
        if ($a == 0 || $b == 0) {
            return (float) $a * (float) $b;
        }
        return DyadicArithmetic::quotient(DyadicArithmetic::product(DyadicArithmetic::decompose($a), DyadicArithmetic::decompose($b)), DyadicArithmetic::ONE);
    }

    /** The caller validates the nonzero divisor. */
    public static function divideNative(int|float $a, int|float $b): float
    {
        if ($a == 0) {
            return (float) $a / (float) $b;
        }
        $numerator = DyadicArithmetic::decompose($a);
        if ($b < 0) {
            $numerator = DyadicArithmetic::negate($numerator);
        }
        return DyadicArithmetic::quotient($numerator, DyadicArithmetic::decompose($b));
    }

    /** Truncated quotient remainder with the dividend's sign. */
    public static function remainderNative(int|float $a, int|float $b): float
    {
        if ($a == 0) {
            return (float) $a;
        }
        [$sign, $n, $nScale] = DyadicArithmetic::decompose($a);
        [, $d, $dScale] = DyadicArithmetic::decompose($b);
        $scale = min($nScale, $dScale);
        $n .= str_repeat('0', $nScale - $scale);
        $d .= str_repeat('0', $dScale - $scale);
        [, $n] = UnsignedBinary::divide($n, $d);
        if ($n === '0') {
            return $sign < 0 ? -0.0 : 0.0;
        }
        return DyadicArithmetic::quotient([$sign, $n, $scale], DyadicArithmetic::ONE);
    }

    /** The caller validates a nonnegative native integer. */
    public static function sqrtInteger(int $value): float
    {
        return DyadicArithmetic::squareRoot(DyadicArithmetic::decompose($value), estimate: sqrt((float) $value));
    }

    /** Round the exact real cube root of a finite native operand. */
    public static function cubeRoot(int|float $value): float
    {
        if ($value == 0) {
            return (float) $value;
        }
        $operand = DyadicArithmetic::decompose($value);
        $operand[0] = 1;
        $root = DyadicArithmetic::roundedRoot($operand, DyadicArithmetic::ONE, 3, estimate: null);

        return $value < 0 ? -$root : $root;
    }

    /**
     * Shared binary64 power contract over the original native base and
     * exponent. The caller validates the finite base and classifies an
     * infinite result. Checked integer-only power remains a public
     * Number/IntegerMath decision, not a floating-point kernel operation.
     *
     * @throws InvalidNumberException|NumberDomainException|NumberDivisionByZeroException
     */
    public static function powerNative(int|float $base, int|float $exponent): float
    {
        if (is_float($exponent) && !is_finite($exponent)) {
            throw new InvalidNumberException('Expected a finite float.');
        }
        if ($base == 0 && $exponent < 0) {
            throw new NumberDivisionByZeroException('Zero cannot have a negative exponent.');
        }
        if ($exponent == 0) {
            return 1.0;
        }
        if ($exponent == 1) {
            return (float) $base;
        }

        if (is_float($exponent) && floor($exponent) !== $exponent) {
            if ($base < 0) {
                throw new NumberDomainException('Fractional power of a negative base.');
            }
            if ($base == 0) {
                return 0.0;
            }
            if ($base == 1) {
                return 1.0;
            }
            if ($exponent === 0.5) {
                // A single binary64 sqrt is sufficient only when converting
                // the base cannot lose native integer bits.
                return is_int($base) && self::losesIntegerPrecision($base)
                    ? self::sqrtInteger($base)
                    : sqrt($base);
            }

            return floor(2.0 * $exponent) === 2.0 * $exponent
                ? self::halfIntegerPower($base, $exponent)
                : self::fractionalPower($base, $exponent);
        }

        // abs(PHP_INT_MIN) is the exactly representable positive power
        // of two; all other native integer magnitudes retain their type.
        $absolute = abs($base);
        $negative = ($base < 0 || ($base == 0 && fdiv(1.0, $base) < 0.0))
            && (is_int($exponent) ? $exponent % 2 !== 0 : fmod($exponent, 2.0) !== 0.0);
        $magnitude = $absolute == 0 || $absolute == 1
            ? (float) $absolute
            : self::integerPower($absolute, $exponent);

        return $negative ? -$magnitude : $magnitude;
    }

    /**
     * Evaluate a positive, finite base other than zero or one without
     * changing the represented integral exponent. An integral float can
     * exceed the native integer range; repeated exact binary halving
     * consumes its bits without narrowing it to a native integer.
     *
     * Directed interval exponentiation bounds the exact power. Agreement
     * of the rounded interval endpoints certifies nearest-even rounding.
     * The precision cap preserves the approximate public power contract.
     */
    public static function integerPower(int|float $base, int|float $exponent): float
    {
        // One correctly rounded native operation suffices for a square
        // or reciprocal when converting the base cannot discard bits.
        if (($exponent == 2 || $exponent == -1) && (is_float($base) || !self::losesIntegerPrecision($base))) {
            $value = (float) $base;
            return $exponent == 2 ? $value * $value : 1.0 / $value;
        }

        return self::roundedIntegralPower($base, $exponent, 1);
    }

    /**
     * The caller supplies a positive finite base and a nonintegral
     * half-integer exponent. Doubling the represented exponent is exact.
     * Bound the integral power before taking the root, without intermediate
     * binary64 overflow or underflow.
     */
    public static function halfIntegerPower(int|float $base, float $exponent): float
    {
        return self::roundedIntegralPower($base, 2.0 * $exponent, 2);
    }

    /**
     * Evaluate a positive finite base to a finite nonintegral binary64
     * exponent other than a half-integer. Every represented exponent is
     * an exact signed integer significand divided by a power of two.
     * Bound the successive square roots before exponentiating, rather
     * than rounding them to binary64 and amplifying their errors.
     */
    public static function fractionalPower(int|float $base, float $exponent): float
    {
        // Every finite positive binary64 or native integer base satisfies
        // |ln(base)| < 745. For |exponent| <= 2^-65 the resulting exp
        // differs from one by less than 2^-54, its smaller half-ULP.
        // This also bounds the number of directed root steps for very
        // small represented exponents without changing the rounded result.
        if (abs($exponent) <= 2.0 ** -65) {
            return 1.0;
        }
        [$sign, $bits, $scale] = DyadicArithmetic::decompose($exponent);

        // A represented nonintegral exponent necessarily has negative scale.
        assert($scale < 0);

        return self::roundedPower($base, $bits, $sign < 0, 1, -$scale);
    }

    /** @param 1|2 $root */
    private static function roundedIntegralPower(int|float $base, int|float $exponent, int $root): float
    {
        // At most four native significands need at most 4 * 64 bits.
        // Keep the entire small power exact, then round the final ratio
        // or square root once. Larger powers still use directed intervals.
        if ($exponent >= -4 && $exponent <= 4) {
            $factor = DyadicArithmetic::decompose($base);
            $magnitude = abs((int) $exponent);
            if ($magnitude < 2) {
                $product = $magnitude === 0 ? DyadicArithmetic::ONE : $factor;
            } else {
                $square = DyadicArithmetic::product($factor, $factor);
                $product = $magnitude === 2
                    ? $square
                    : DyadicArithmetic::product($square, $magnitude === 3 ? $factor : $square);
            }

            return $exponent < 0
                ? self::roundPowerRatio(DyadicArithmetic::ONE, $product, $root)
                : self::roundPowerRatio($product, DyadicArithmetic::ONE, $root);
        }

        [$sign, $bits, $scale] = DyadicArithmetic::decompose($exponent);
        // Every integral native operand has a nonnegative binary scale.
        // The magnitude string also represents PHP_INT_MIN and integral
        // binary64 exponents beyond PHP_INT_MAX without narrowing.
        $magnitude = $bits . str_repeat('0', $scale);

        return self::roundedPower($base, $magnitude, $sign < 0, $root);
    }

    /**
     * @param non-empty-string $magnitude Canonical unsigned binary integer.
     * @param 1|2 $root
     * @param int<0, max> $rootSteps
     */
    private static function roundedPower(int|float $base, string $magnitude, bool $reciprocal, int $root, int $rootSteps = 0): float
    {
        $one = DyadicArithmetic::ONE;
        $factor = DyadicArithmetic::decompose($base);
        $lower = $upper = $one;
        // Bound the final root, not the intermediate integral power.
        $limit = 2048 * $root;
        foreach ([128, 256, 512, 1024] as $precision) {
            $bounds = PowerInterval::calculate($factor, $magnitude, $rootSteps, $precision, $limit);
            if ($bounds === 1) {
                return $reciprocal ? 0.0 : INF;
            }
            if ($bounds === -1) {
                return $reciprocal ? INF : 0.0;
            }

            [$lower, $upper] = $bounds;
            $lo = $reciprocal
                ? self::roundPowerRatio($one, $upper, $root)
                : self::roundPowerRatio($lower, $one, $root);
            $hi = $reciprocal
                ? self::roundPowerRatio($one, $lower, $root)
                : self::roundPowerRatio($upper, $one, $root);
            if ($lo === $hi) {
                return $lo;
            }
        }

        // If the bounded interval still straddles a binary64 rounding
        // boundary, round its midpoint rather than an arbitrary endpoint.
        $middle = DyadicArithmetic::sum([$lower, $upper]);
        --$middle[2];
        return $reciprocal
            ? self::roundPowerRatio($one, $middle, $root)
            : self::roundPowerRatio($middle, $one, $root);
    }

    /**
     * @param Dyadic $numerator
     * @param Dyadic $denominator
     * @param 1|2 $root
     */
    private static function roundPowerRatio(array $numerator, array $denominator, int $root): float
    {
        return $root === 1
            ? DyadicArithmetic::quotient($numerator, $denominator)
            : DyadicArithmetic::squareRoot($numerator, $denominator);
    }

    public static function lerp(float $start, float $end, float $position): float
    {
        $a = DyadicArithmetic::decompose($start);
        $b = DyadicArithmetic::decompose($end);
        $t = DyadicArithmetic::decompose($position);
        $numerator = DyadicArithmetic::sum([$a, DyadicArithmetic::product($t, $b), DyadicArithmetic::negate(DyadicArithmetic::product($t, $a))]);
        return DyadicArithmetic::quotient($numerator, DyadicArithmetic::ONE);
    }

    public static function map(float $value, float $fromMin, float $fromMax, float $toMin, float $toMax): float
    {
        $x = DyadicArithmetic::decompose($value);
        $a = DyadicArithmetic::decompose($fromMin);
        $b = DyadicArithmetic::decompose($fromMax);
        $c = DyadicArithmetic::decompose($toMin);
        $d = DyadicArithmetic::decompose($toMax);
        // c*(b-x) + d*(x-a), expanded before rounding any intermediate.
        $numerator = DyadicArithmetic::sum([
            DyadicArithmetic::product($c, $b), DyadicArithmetic::negate(DyadicArithmetic::product($c, $x)),
            DyadicArithmetic::product($d, $x), DyadicArithmetic::negate(DyadicArithmetic::product($d, $a)),
        ]);
        $denominator = DyadicArithmetic::sum([$b, DyadicArithmetic::negate($a)]);
        return DyadicArithmetic::quotient($numerator, $denominator);
    }

    /** Decide 2*value <= minimum+maximum without intermediate rounding. */
    public static function isAtOrBeforeMidpoint(float $value, float $minimum, float $maximum): bool
    {
        $twice = DyadicArithmetic::decompose($value);
        ++$twice[2];

        return DyadicArithmetic::sum([
            $twice,
            DyadicArithmetic::negate(DyadicArithmetic::decompose($minimum)),
            DyadicArithmetic::negate(DyadicArithmetic::decompose($maximum)),
        ])[0] <= 0;
    }

    /**
     * Compare the exact represented operands against nonnegative tolerances.
     * All inputs are validated by the public caller.
     */
    public static function isWithinTolerance(float $a, float $b, float $absolute, float $relative): bool
    {
        $distance = DyadicArithmetic::sum([
            DyadicArithmetic::decompose(max($a, $b)),
            DyadicArithmetic::negate(DyadicArithmetic::decompose(min($a, $b))),
        ]);
        $negativeDistance = DyadicArithmetic::negate($distance);
        if (DyadicArithmetic::sum([DyadicArithmetic::decompose($absolute), $negativeDistance])[0] >= 0) {
            return true;
        }
        if ($relative === 0.0) {
            return false;
        }

        $allowance = DyadicArithmetic::product(DyadicArithmetic::decompose(max(abs($a), abs($b))), DyadicArithmetic::decompose($relative));
        return DyadicArithmetic::sum([$allowance, $negativeDistance])[0] >= 0;
    }

    /**
     * Decide whether the exact magnitude of a represented binary64 quotient
     * is within both tolerance bounds of a positive integer candidate.
     * The caller validates finite operands, nonzero divisor and policy bounds.
     */
    public static function isWithinQuotientTolerance(
        float $value,
        float $divisor,
        float $integer,
        float $absoluteTolerance,
        float $relativeTolerance,
        float $maximumQuotient,
    ): bool {
        $a = DyadicArithmetic::decompose(abs($value));
        $b = DyadicArithmetic::decompose(abs($divisor));
        if (DyadicArithmetic::compareMagnitude($a, DyadicArithmetic::product($b, DyadicArithmetic::decompose($maximumQuotient))) > 0) {
            return false;
        }

        // Multiply both inequalities by the positive divisor magnitude.
        // No rounded division or rounded product determines acceptance.
        $delta = DyadicArithmetic::sum([$a, DyadicArithmetic::negate(DyadicArithmetic::product($b, DyadicArithmetic::decompose($integer)))]);
        $magnitude = [$delta[0] === 0 ? 0 : 1, $delta[1], $delta[2]];
        if (DyadicArithmetic::compareMagnitude($magnitude, DyadicArithmetic::product($b, DyadicArithmetic::decompose($absoluteTolerance))) > 0) {
            return false;
        }

        $scale = DyadicArithmetic::compareMagnitude($a, $b) >= 0 ? $a : $b;

        return DyadicArithmetic::compareMagnitude($magnitude, DyadicArithmetic::product($scale, DyadicArithmetic::decompose($relativeTolerance))) <= 0;
    }

    /**
     * Round the exact product/quotient of three finite native operands.
     * The caller supplies a nonzero divisor and validates the final range.
     * With integer preference, an exact native integral ratio is returned
     * before rounding; ordinary binary64 callers retain their float contract.
     * @return ($preferInteger is false ? float : int|float)
     */
    public static function multiplyDivide(int|float $a, int|float $b, int|float $divisor, bool $preferInteger = false): int|float
    {
        if ($a == 0 || $b == 0) {
            // Multiplying by zero is safe and preserves the IEEE zero sign.
            return ((float) $a * (float) $b) / (float) $divisor;
        }

        $numerator = DyadicArithmetic::product(DyadicArithmetic::decompose($a), DyadicArithmetic::decompose($b));
        $denominator = DyadicArithmetic::decompose($divisor);
        if ($denominator[0] < 0) {
            $numerator = DyadicArithmetic::negate($numerator);
            $denominator = DyadicArithmetic::negate($denominator);
        }

        if ($preferInteger) {
            $integer = DyadicArithmetic::tryIntegerQuotient($numerator, $denominator);
            if ($integer !== null) {
                return $integer;
            }
        }

        return DyadicArithmetic::quotient($numerator, $denominator);
    }

    /**
     * Exact Euclidean distance for finite binary64 coordinate pairs.
     * Square the represented differences without intermediate rounding.
     *
     * @param non-empty-list<array{float, float}> $coordinates
     */
    public static function distance(array $coordinates, ?float $estimate = null): float
    {
        $terms = [];
        foreach ($coordinates as [$from, $to]) {
            if ($from === $to) {
                continue;
            }
            $a = DyadicArithmetic::decompose($from);
            $b = DyadicArithmetic::decompose($to);
            $cross = DyadicArithmetic::product($a, $b);

            // a^2 + b^2 - 2ab, without rounding the coordinate difference.
            $terms[] = DyadicArithmetic::product($a, $a);
            $terms[] = DyadicArithmetic::product($b, $b);
            $terms[] = [-$cross[0], $cross[1], $cross[2] + 1];
        }

        if ($terms === []) {
            return 0.0;
        }

        return DyadicArithmetic::squareRoot(DyadicArithmetic::sum($terms), estimate: $estimate);
    }
}
