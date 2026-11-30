<?php

declare(strict_types=1);

namespace Componenta\Number\Internal;

use Componenta\Number\Exception\NumberDomainException;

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
 * @phpstan-type Dyadic array{-1|0|1, non-empty-string, int}
 */
final class Binary64Arithmetic
{
    private function __construct() {}

    /**
     * Round each term of start + i*step from an exact dyadic accumulator.
     * The previous rounded term is never fed back into the progression.
     * Only finite, validated, direction-compatible operands reach here.
     * @return \Generator<int, float>
     * @throws NumberDomainException
     */
    public static function floatingSequence(float $start, float $end, float $step): \Generator
    {
        $state = self::decompose($start);
        $increment = self::decompose($step);
        $value = $start;
        $ascending = $step > 0.0;

        while ($ascending ? $value <= $end : $value >= $end) {
            yield $value;
            if ($value === $end) {
                return;
            }

            // Retain the exact sum, including low bits below the output ULP.
            // Its width stays bounded by the binary64 exponent range while
            // yielded values are finite; no native index can overflow.
            $state = self::sum([$state, $increment]);
            $next = self::quotient($state, [1, '1', 0]);
            if (!is_finite($next)) {
                return;
            }
            if ($next === $value) {
                throw new NumberDomainException('Float step no longer advances the sequence.');
            }
            $value = $next;
        }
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
        return self::quotient(self::sum([self::decompose($a), self::decompose($b)]), [1, '1', 0]);
    }

    public static function subtractNative(int|float $a, int|float $b): float
    {
        return self::quotient(self::sum([self::decompose($a), self::negate(self::decompose($b))]), [1, '1', 0]);
    }

    public static function multiplyNative(int|float $a, int|float $b): float
    {
        if ($a == 0 || $b == 0) {
            return (float) $a * (float) $b;
        }
        return self::quotient(self::product(self::decompose($a), self::decompose($b)), [1, '1', 0]);
    }

    /** The caller validates the nonzero divisor. */
    public static function divideNative(int|float $a, int|float $b): float
    {
        if ($a == 0) {
            return (float) $a / (float) $b;
        }
        $numerator = self::decompose($a);
        if ($b < 0) {
            $numerator = self::negate($numerator);
        }
        return self::quotient($numerator, self::decompose($b));
    }

    /** Truncated quotient remainder with the dividend's sign. */
    public static function remainderNative(int|float $a, int|float $b): float
    {
        if ($a == 0) {
            return (float) $a;
        }
        [$sign, $n, $nScale] = self::decompose($a);
        [, $d, $dScale] = self::decompose($b);
        $scale = min($nScale, $dScale);
        $n .= str_repeat('0', $nScale - $scale);
        $d .= str_repeat('0', $dScale - $scale);
        for ($shift = strlen($n) - strlen($d); $shift >= 0; --$shift) {
            $candidate = $d . str_repeat('0', $shift);
            if (self::compare($n, $candidate) >= 0) {
                $n = self::subtract($n, $candidate);
            }
        }
        if ($n === '0') {
            return $sign < 0 ? -0.0 : 0.0;
        }
        return self::quotient([$sign, $n, $scale], [1, '1', 0]);
    }

    /** The caller validates a nonnegative native integer. */
    public static function sqrtInteger(int $value): float
    {
        return self::squareRoot(self::decompose($value), estimate: sqrt((float) $value));
    }

    /** Round the exact real cube root of a finite native operand. */
    public static function cubeRoot(int|float $value): float
    {
        if ($value == 0) {
            return (float) $value;
        }
        $operand = self::decompose($value);
        $operand[0] = 1;
        // The scaled native approximation is only a seed. Exact cubed
        // candidates certify the result, including if libm is inaccurate.
        $absolute = abs((float) $value);
        $k = max(-358, min(341, (int) floor(log($absolute, 2.0) / 3.0)));
        $estimate = pow($absolute / (2.0 ** (3 * $k)), 1.0 / 3.0) * (2.0 ** $k);
        $root = self::roundedRoot($operand, [1, '1', 0], 3, $estimate);

        return $value < 0 ? -$root : $root;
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
        return self::roundedPower($base, $exponent, 1);
    }

    /**
     * The caller supplies a positive finite base and a nonintegral
     * half-integer exponent. Doubling the represented exponent is exact.
     * Bound the integral power before taking the root, without intermediate
     * binary64 overflow or underflow.
     */
    public static function halfIntegerPower(int|float $base, float $exponent): float
    {
        return self::roundedPower($base, 2.0 * $exponent, 2);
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
        [$sign, $bits, $scale] = self::decompose($exponent);
        // At most 53 bits, exactly representable even on 32-bit PHP.
        $numerator = (float) bindec($bits);
        return self::roundedPower($base, $sign < 0 ? -$numerator : $numerator, 1, -$scale);
    }

    /** @param 1|2 $root */
    private static function roundedPower(int|float $base, int|float $exponent, int $root, int $rootSteps = 0): float
    {
        $one = [1, '1', 0];
        $factor = self::decompose($base);
        $reciprocal = $exponent < 0;
        // Negative magnitude is representable even for PHP_INT_MIN.
        $magnitude = $exponent > 0 ? -$exponent : $exponent;
        $lower = $upper = $one;
        // Bound the final root, not the intermediate integral power.
        $limit = 2048 * $root;
        for ($precision = 128; $precision <= 1024; $precision *= 2) {
            $lower = $upper = $one;
            $lowFactor = $highFactor = $factor;
            for ($step = 0; $step < $rootSteps; ++$step) {
                $lowFactor = self::rootBound($lowFactor, $precision, false);
                $highFactor = self::rootBound($highFactor, $precision, true);
            }
            $remaining = $magnitude;
            while ($remaining != 0) {
                if (is_int($remaining) ? $remaining % 2 !== 0 : fmod($remaining, 2.0) !== 0.0) {
                    $lower = self::powerBound($lower, $lowFactor, $precision, false);
                    $upper = self::powerBound($upper, $highFactor, $precision, true);
                }
                $remaining = is_int($remaining) ? intdiv($remaining, 2) : ceil($remaining * 0.5);
                if ($remaining == 0) {
                    break;
                }
                $lowFactor = self::powerBound($lowFactor, $lowFactor, $precision, false);
                $highFactor = self::powerBound($highFactor, $highFactor, $precision, true);
                // Some remaining bit must be set. All positive powers
                // move away from one in the same direction, so these
                // conservative bounds also cover the eventual result.
                if (strlen($lowFactor[1]) - 1 + $lowFactor[2] >= $limit) {
                    return $reciprocal ? 0.0 : INF;
                }
                if (strlen($highFactor[1]) - 1 + $highFactor[2] <= -$limit) {
                    return $reciprocal ? INF : 0.0;
                }
            }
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
        $middle = self::sum([$lower, $upper]);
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
            ? self::quotient($numerator, $denominator)
            : self::squareRoot($numerator, $denominator);
    }

    /**
     * Directed square-root bound for a positive dyadic with a
     * significand of at most $precision bits. Scale the radicand
     * exactly, take its integer square root, and use the remainder
     * to decide whether the upper bound must be incremented.
     *
     * @param Dyadic $value
     * @return Dyadic
     */
    private static function rootBound(array $value, int $precision, bool $upward): array
    {
        [, $bits, $exponent] = $value;
        $scale = (int) floor((strlen($bits) - 1 + $exponent) / 2) - $precision + 1;
        // The input has at most $precision bits. The required
        // radicand shift is nonnegative and introduces no rounding.
        $bits .= str_repeat('0', $exponent - 2 * $scale);
        if (strlen($bits) % 2 !== 0) {
            $bits = '0' . $bits;
        }

        // Restoring integer square root, consuming two binary digits
        // per iteration. If q is the partial root, the trial increment
        // for the next root bit is (2q+1)^2 - (2q)^2 = 4q+1.
        $remainder = $root = '0';
        for ($i = 0, $length = strlen($bits); $i < $length; $i += 2) {
            $remainder = self::trim($remainder . substr($bits, $i, 2));
            $trial = self::trim($root . '01');
            $root = self::trim($root . '0');
            if (self::compare($remainder, $trial) >= 0) {
                $remainder = self::subtract($remainder, $trial);
                $root[strlen($root) - 1] = '1';
            }
        }

        if ($upward && $remainder !== '0') {
            $root = self::add($root, '1');
        }
        $trimmed = rtrim($root, '0');
        if ($trimmed === '') {
            throw new \LogicException('Expected a positive square-root significand.');
        }
        return [1, $trimmed, $scale + strlen($root) - strlen($trimmed)];
    }

    /**
     * Multiply positive dyadics, truncating the exact significand outward.
     *
     * @param Dyadic $a
     * @param Dyadic $b
     * @return Dyadic
     */
    private static function powerBound(array $a, array $b, int $precision, bool $upward): array
    {
        [, $bits, $scale] = self::product($a, $b);
        $discard = strlen($bits) - $precision;
        if ($discard > 0) {
            $increment = $upward && strspn($bits, '0', $precision) !== $discard;
            $bits = substr($bits, 0, $precision);
            $scale += $discard;
            if ($increment) {
                $bits = self::add($bits, '1');
            }
        }
        $trimmed = rtrim($bits, '0');
        if ($trimmed === '') {
            throw new \LogicException('Expected a positive power significand.');
        }
        return [1, $trimmed, $scale + strlen($bits) - strlen($trimmed)];
    }

    public static function lerp(float $start, float $end, float $position): float
    {
        $a = self::decompose($start);
        $b = self::decompose($end);
        $t = self::decompose($position);
        $numerator = self::sum([$a, self::product($t, $b), self::negate(self::product($t, $a))]);
        return self::quotient($numerator, [1, '1', 0]);
    }

    public static function map(float $value, float $fromMin, float $fromMax, float $toMin, float $toMax): float
    {
        $x = self::decompose($value);
        $a = self::decompose($fromMin);
        $b = self::decompose($fromMax);
        $c = self::decompose($toMin);
        $d = self::decompose($toMax);
        // c*(b-x) + d*(x-a), expanded before rounding any intermediate.
        $numerator = self::sum([
            self::product($c, $b), self::negate(self::product($c, $x)),
            self::product($d, $x), self::negate(self::product($d, $a)),
        ]);
        $denominator = self::sum([$b, self::negate($a)]);
        return self::quotient($numerator, $denominator);
    }

    /** Decide 2*value <= minimum+maximum without intermediate rounding. */
    public static function isAtOrBeforeMidpoint(float $value, float $minimum, float $maximum): bool
    {
        $twice = self::decompose($value);
        ++$twice[2];

        return self::sum([
            $twice,
            self::negate(self::decompose($minimum)),
            self::negate(self::decompose($maximum)),
        ])[0] <= 0;
    }

    /**
     * Compare the exact represented operands against nonnegative tolerances.
     * All inputs are validated by the public caller.
     */
    public static function isWithinTolerance(float $a, float $b, float $absolute, float $relative): bool
    {
        $distance = self::sum([
            self::decompose(max($a, $b)),
            self::negate(self::decompose(min($a, $b))),
        ]);
        $negativeDistance = self::negate($distance);
        if (self::sum([self::decompose($absolute), $negativeDistance])[0] >= 0) {
            return true;
        }
        if ($relative === 0.0) {
            return false;
        }

        $allowance = self::product(self::decompose(max(abs($a), abs($b))), self::decompose($relative));
        return self::sum([$allowance, $negativeDistance])[0] >= 0;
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
        $a = self::decompose(abs($value));
        $b = self::decompose(abs($divisor));
        if (self::compareMagnitude($a, self::product($b, self::decompose($maximumQuotient))) > 0) {
            return false;
        }

        // Multiply both inequalities by the positive divisor magnitude.
        // No rounded division or rounded product determines acceptance.
        $delta = self::sum([$a, self::negate(self::product($b, self::decompose($integer)))]);
        $magnitude = [$delta[0] === 0 ? 0 : 1, $delta[1], $delta[2]];
        if (self::compareMagnitude($magnitude, self::product($b, self::decompose($absoluteTolerance))) > 0) {
            return false;
        }

        $scale = self::compareMagnitude($a, $b) >= 0 ? $a : $b;

        return self::compareMagnitude($magnitude, self::product($scale, self::decompose($relativeTolerance))) <= 0;
    }

    /**
     * Round the exact product/quotient of three finite binary64 operands.
     * The caller supplies a nonzero divisor and validates the final range.
     */
    public static function multiplyDivide(float $a, float $b, float $divisor): float
    {
        if ($a == 0.0 || $b == 0.0) {
            return ($a * $b) / $divisor;
        }

        $numerator = self::product(self::decompose($a), self::decompose($b));
        if ($divisor < 0.0) {
            $numerator = self::negate($numerator);
        }

        return self::quotient($numerator, self::decompose(abs($divisor)));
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
            $a = self::decompose($from);
            $b = self::decompose($to);
            $cross = self::product($a, $b);

            // a^2 + b^2 - 2ab, without rounding the coordinate difference.
            $terms[] = self::product($a, $a);
            $terms[] = self::product($b, $b);
            $terms[] = [-$cross[0], $cross[1], $cross[2] + 1];
        }

        if ($terms === []) {
            return 0.0;
        }

        return self::squareRoot(self::sum($terms), estimate: $estimate);
    }

    /**
     * Round the square root of an exact nonnegative dyadic ratio once,
     * nearest-even. Compare squared candidates and midpoints after
     * cross-multiplication, rather than rounding the ratio before sqrt.
     * A unit denominator retains the original squared-distance fast path.
     *
     * @param Dyadic $value Nonnegative numerator.
     * @param Dyadic $denominator Positive denominator.
     */
    private static function squareRoot(array $value, array $denominator = [1, '1', 0], ?float $estimate = null): float
    {
        return self::roundedRoot($value, $denominator, 2, $estimate);
    }

    /**
     * @param Dyadic $value
     * @param Dyadic $denominator
     * @param 2|3 $degree
     */
    private static function roundedRoot(array $value, array $denominator, int $degree, ?float $estimate): float
    {
        if ($value[0] === 0) {
            return 0.0;
        }

        $unitDenominator = $denominator === [1, '1', 0];
        if ($unitDenominator) {
            $top = strlen($value[1]) - 1 + $value[2];
        } else {
            $top = strlen($value[1]) + $value[2] - strlen($denominator[1]) - $denominator[2];
            $scaledDenominator = $denominator;
            $scaledDenominator[2] += $top;
            if (self::compareMagnitude($value, $scaledDenominator) < 0) {
                --$top;
            }
        }
        $exponent = (int) floor($top / $degree);
        if ($exponent > 1023) {
            return INF;
        }
        if ($exponent < -1075) {
            return 0.0;
        }
        $scale = max(-1074, $exponent - 52);

        // Find the floor of the exact root on the selected binary64 grid.
        // A native estimate is only a performance hint; never use it
        // unless exact power comparisons certify the bracketing grid points.
        $q = 0.0;
        $verified = false;
        if ($estimate !== null && is_finite($estimate) && $estimate >= 0.0) {
            $guess = min(9_007_199_254_740_991.0, floor($estimate / (2.0 ** $scale)));
            for ($attempt = 0; $attempt < 3; ++$attempt) {
                if (self::compareRootCoefficient($guess, $scale, $degree, $value, $denominator) > 0) {
                    $guess -= 1.0;
                } elseif (self::compareRootCoefficient($guess + 1.0, $scale, $degree, $value, $denominator) <= 0) {
                    $guess += 1.0;
                } else {
                    $q = $guess;
                    $verified = true;
                    break;
                }
                if ($guess < 0.0 || $guess >= 9_007_199_254_740_992.0) {
                    break;
                }
            }
        }
        if (!$verified) {
            // At most 53 integer bits, exact even on native 32-bit PHP.
            for ($bit = 52; $bit >= 0; --$bit) {
                $candidate = $q + 2.0 ** $bit;
                if (self::compareRootCoefficient($candidate, $scale, $degree, $value, $denominator) <= 0) {
                    $q = $candidate;
                }
            }
        }

        $coefficient = self::decompose($q);
        // The exact midpoint contains 2q+1, potentially 54 bits.
        $midpoint = [
            1,
            self::trim($coefficient[1] . str_repeat('0', $coefficient[2]) . '1'),
            $scale - 1,
        ];
        $power = self::rootPower($midpoint, $degree, $denominator);
        $comparison = self::compareMagnitude($value, $power);
        if ($comparison > 0 || ($comparison === 0 && fmod($q, 2.0) !== 0.0)) {
            $q += 1.0;
        }

        return $q * 2.0 ** $scale;
    }

    /**
     * @param 2|3 $degree
     * @param Dyadic $value
     * @param Dyadic $denominator
     * @return -1|0|1
     */
    private static function compareRootCoefficient(float $candidate, int $scale, int $degree, array $value, array $denominator): int
    {
        $dyadic = self::decompose($candidate);
        $dyadic[2] += $scale;

        return self::compareMagnitude(self::rootPower($dyadic, $degree, $denominator), $value);
    }

    /**
     * @param Dyadic $value
     * @param 2|3 $degree
     * @param Dyadic $denominator
     * @return Dyadic
     */
    private static function rootPower(array $value, int $degree, array $denominator): array
    {
        $power = self::product($value, $value);
        if ($degree === 3) {
            $power = self::product($power, $value);
        }
        return $denominator === [1, '1', 0] ? $power : self::product($power, $denominator);
    }

    /**
     * Compare nonnegative dyadic magnitudes without aligning exponents
     * unless their binary orders match.
     *
     * @param Dyadic $a
     * @param Dyadic $b
     * @return -1|0|1
     */
    private static function compareMagnitude(array $a, array $b): int
    {
        if ($a[0] === 0 || $b[0] === 0) {
            return $a[0] <=> $b[0];
        }
        $lengthA = strlen($a[1]);
        $lengthB = strlen($b[1]);
        $order = ($lengthA + $a[2]) <=> ($lengthB + $b[2]);
        if ($order !== 0) {
            return $order;
        }
        $length = max($lengthA, $lengthB);

        return strcmp(str_pad($a[1], $length, '0'), str_pad($b[1], $length, '0')) <=> 0;
    }

    /** @return Dyadic */
    private static function decompose(int|float $value): array
    {
        if ($value == 0) {
            return [0, '0', 0];
        }
        if (is_int($value)) {
            if ($value === PHP_INT_MIN) {
                return [-1, '1', PHP_INT_SIZE * 8 - 1];
            }
            $bits = decbin($value < 0 ? -$value : $value);
            $trimmed = rtrim($bits, '0');
            if ($trimmed === '') {
                throw new \LogicException('Nonzero integer coefficient expected.');
            }
            return [$value < 0 ? -1 : 1, $trimmed, strlen($bits) - strlen($trimmed)];
        }
        $hex = bin2hex(pack('E', $value));
        $biased = (int) hexdec(substr($hex, 0, 3)) & 0x7ff;
        $bits = $biased === 0 ? '' : '1';
        for ($i = 3; $i < 16; ++$i) {
            $bits .= str_pad(decbin((int) hexdec($hex[$i])), 4, '0', STR_PAD_LEFT);
        }
        $exponent = $biased === 0 ? -1074 : $biased - 1075;
        $bits = self::trim($bits);
        $trimmed = rtrim($bits, '0');
        if ($trimmed === '') {
            throw new \LogicException('Nonzero binary64 coefficient expected.');
        }
        return [$value < 0.0 ? -1 : 1, $trimmed, $exponent + strlen($bits) - strlen($trimmed)];
    }

    /**
     * @param Dyadic $value
     * @return Dyadic
     */
    private static function negate(array $value): array
    {
        return [-$value[0], $value[1], $value[2]];
    }

    /**
     * @param Dyadic $a
     * @param Dyadic $b
     * @return Dyadic
     */
    private static function product(array $a, array $b): array
    {
        if ($a[0] === 0 || $b[0] === 0) {
            return [0, '0', 0];
        }
        // Use 15-bit limbs for bounded significands of any supported size;
        // multiply-accumulate intermediates also fit a signed 32-bit int.
        $left = self::limbs($a[1]);
        $right = self::limbs($b[1]);
        $result = array_fill(0, count($left) + count($right), 0);
        foreach ($left as $i => $x) {
            $carry = 0;
            foreach ($right as $j => $y) {
                $word = $result[$i + $j] + $x * $y + $carry;
                $result[$i + $j] = $word & 32767;
                $carry = $word >> 15;
            }
            $result[$i + count($right)] = $carry;
        }
        $bits = '';
        foreach (array_reverse($result) as $word) {
            $bits .= str_pad(decbin($word), 15, '0', STR_PAD_LEFT);
        }
        return [$a[0] === $b[0] ? 1 : -1, self::trim($bits), $a[2] + $b[2]];
    }

    /** @return list<int> */
    private static function limbs(string $bits): array
    {
        $result = [];
        for ($end = strlen($bits); $end > 0; $end -= 15) {
            $start = max(0, $end - 15);
            $result[] = (int) bindec(substr($bits, $start, $end - $start));
        }
        return $result;
    }

    /**
     * @param non-empty-list<Dyadic> $terms
     * @return Dyadic
     */
    private static function sum(array $terms): array
    {
        $exponent = min(array_column($terms, 2));
        $positive = '0';
        $negative = '0';
        foreach ($terms as [$sign, $bits, $scale]) {
            if ($sign === 0) {
                continue;
            }
            $aligned = $bits . str_repeat('0', $scale - $exponent);
            if ($sign > 0) {
                $positive = self::add($positive, $aligned);
            } else {
                $negative = self::add($negative, $aligned);
            }
        }
        return match (self::compare($positive, $negative)) {
            0 => [0, '0', 0],
            1 => [1, self::subtract($positive, $negative), $exponent],
            -1 => [-1, self::subtract($negative, $positive), $exponent],
        };
    }

    /**
     * @param Dyadic $numerator
     * @param Dyadic $denominator
     */
    private static function quotient(array $numerator, array $denominator): float
    {
        [$sign, $n, $nScale] = $numerator;
        [, $d, $dScale] = $denominator;
        if ($sign === 0) {
            return 0.0;
        }
        // Canonicalize powers of two before division. A dyadic result
        // can be rounded directly from its significand and sticky bits.
        $denominatorBits = rtrim($d, '0');
        $dScale += strlen($d) - strlen($denominatorBits);
        if ($denominatorBits === '1') {
            return self::roundDyadic($sign, $n, $nScale - $dScale);
        }
        $numeratorBits = rtrim($n, '0');
        $nScale += strlen($n) - strlen($numeratorBits);
        if ($numeratorBits === $denominatorBits) {
            return self::roundDyadic($sign, '1', $nScale - $dScale);
        }
        if ($numeratorBits === '' || $denominatorBits === '') {
            throw new \LogicException('Expected nonzero ratio coefficients.');
        }
        $n = $numeratorBits;
        $d = $denominatorBits;
        $relative = strlen($n) - strlen($d);
        $comparison = $relative >= 0
            ? self::compare($n, $d . str_repeat('0', $relative))
            : self::compare($n . str_repeat('0', -$relative), $d);
        $exponent = $relative - ($comparison < 0 ? 1 : 0) + $nScale - $dScale;
        if ($exponent > 1023) {
            return $sign < 0 ? -INF : INF;
        }
        if ($exponent < -1075) {
            return $sign < 0 ? -0.0 : 0.0;
        }
        $scale = max(-1074, $exponent - 52);
        $shift = $nScale - $dScale - $scale;
        if ($shift >= 0) {
            $n .= str_repeat('0', $shift);
        } else {
            $d .= str_repeat('0', -$shift);
        }
        // When aligned coefficients fit native positive integers, exact
        // division and remainder avoid the binary-string long division.
        // Otherwise the bounded significand still has at most 53 bits.
        if (strlen($n) < PHP_INT_SIZE * 8 && strlen($d) < PHP_INT_SIZE * 8) {
            $ni = (int) bindec($n);
            $di = (int) bindec($d);
            $q = (float) intdiv($ni, $di);
            $remainder = $ni % $di;
            // Compare r with d-r instead of doubling a native integer.
            $half = $remainder <=> ($di - $remainder);
        } else {
            $q = 0.0;
            for ($i = strlen($n) - strlen($d); $i >= 0; --$i) {
                $q *= 2.0;
                $candidate = $d . str_repeat('0', $i);
                if (self::compare($n, $candidate) >= 0) {
                    $n = self::subtract($n, $candidate);
                    $q += 1.0;
                }
            }
            $half = $n === '0' ? -1 : self::compare($n . '0', $d);
        }
        if ($half > 0 || ($half === 0 && fmod($q, 2.0) !== 0.0)) {
            $q += 1.0;
        }
        $value = $q * (2.0 ** $scale);
        return $sign < 0 ? -$value : $value;
    }

    /**
     * Round an exact nonzero dyadic to nearest-even without division.
     * @param non-empty-string $bits
     */
    private static function roundDyadic(int $sign, string $bits, int $exponent): float
    {
        $length = strlen($bits);
        $top = $length - 1 + $exponent;
        if ($top > 1023) {
            return $sign < 0 ? -INF : INF;
        }
        if ($top < -1075) {
            return $sign < 0 ? -0.0 : 0.0;
        }
        $scale = max(-1074, $top - 52);
        $discard = $scale - $exponent;
        if ($discard <= 0) {
            $q = (float) bindec($bits . str_repeat('0', -$discard));
        } else {
            $keep = $length - $discard;
            $q = $keep === 0 ? 0.0 : (float) bindec(substr($bits, 0, $keep));
            // The first discarded bit identifies the halfway point;
            // remaining nonzero bits distinguish above-half from a tie.
            if ($bits[$keep] === '1'
                && (strspn($bits, '0', $keep + 1) !== $discard - 1 || fmod($q, 2.0) !== 0.0)) {
                $q += 1.0;
            }
        }
        $value = $q * (2.0 ** $scale);
        return $sign < 0 ? -$value : $value;
    }

    /** @return non-empty-string */
    private static function trim(string $bits): string
    {
        $bits = ltrim($bits, '0');
        return $bits === '' ? '0' : $bits;
    }

    /** @return -1|0|1 */
    private static function compare(string $a, string $b): int
    {
        return (strlen($a) <=> strlen($b)) ?: (strcmp($a, $b) <=> 0);
    }

    /** @return non-empty-string */
    private static function add(string $a, string $b): string
    {
        $i = strlen($a) - 1;
        $j = strlen($b) - 1;
        $carry = 0;
        $result = '';
        while ($i >= 0 || $j >= 0 || $carry !== 0) {
            $word = ($i >= 0 ? (int) $a[$i] : 0) + ($j >= 0 ? (int) $b[$j] : 0) + $carry;
            $result .= (string) ($word & 1);
            $carry = $word >> 1;
            --$i;
            --$j;
        }
        return self::trim(strrev($result));
    }

    /**
     * Subtract unsigned a >= b.
     * @return non-empty-string
     */
    private static function subtract(string $a, string $b): string
    {
        $j = strlen($b) - 1;
        $borrow = 0;
        $result = '';
        for ($i = strlen($a) - 1; $i >= 0; --$i) {
            $word = (int) $a[$i] - ($j >= 0 ? (int) $b[$j] : 0) - $borrow;
            $result .= (string) ($word & 1);
            $borrow = $word < 0 ? 1 : 0;
            --$j;
        }
        return self::trim(strrev($result));
    }
}
