<?php

declare(strict_types=1);

namespace Componenta\Number\Internal;

/**
 * Exact arithmetic on signed dyadic values sign * coefficient * 2^exponent.
 * Coefficients are canonical unsigned binary integers; a nonzero value may
 * have trailing zero bits unless normalized by decompose or a directed bound.
 * Directed bounds retain the requested maximum significant-bit precision.
 * Final ratio and root operations round once to nearest-even binary64.
 *
 * @internal
 * @phpstan-type Dyadic array{-1|0|1, non-empty-string, int}
 */
final class DyadicArithmetic
{
    /** @var Dyadic */
    public const array ZERO = [0, '0', 0];

    /** @var Dyadic */
    public const array ONE = [1, '1', 0];

    private function __construct() {}

    /** Exact represented finite native value; both zero signs become numerical zero.
     * @return Dyadic
     */
    public static function decompose(int|float $value): array
    {
        if ($value == 0) {
            return self::ZERO;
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
        $bits = UnsignedBinary::trim($bits);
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
    public static function negate(array $value): array
    {
        return [-$value[0], $value[1], $value[2]];
    }

    /**
     * @param Dyadic $a
     * @param Dyadic $b
     * @return Dyadic
     */
    public static function product(array $a, array $b): array
    {
        if ($a[0] === 0 || $b[0] === 0) {
            return self::ZERO;
        }
        return [$a[0] === $b[0] ? 1 : -1, UnsignedBinary::multiply($a[1], $b[1]), $a[2] + $b[2]];
    }

    /**
     * @param non-empty-list<Dyadic> $terms
     * @return Dyadic
     */
    public static function sum(array $terms): array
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
                $positive = UnsignedBinary::add($positive, $aligned);
            } else {
                $negative = UnsignedBinary::add($negative, $aligned);
            }
        }
        return match (UnsignedBinary::compare($positive, $negative)) {
            0 => self::ZERO,
            1 => [1, UnsignedBinary::subtract($positive, $negative), $exponent],
            -1 => [-1, UnsignedBinary::subtract($negative, $positive), $exponent],
        };
    }

    /**
     * Compare nonnegative dyadic magnitudes without aligning exponents
     * unless their binary orders match.
     *
     * @param Dyadic $a
     * @param Dyadic $b
     * @return -1|0|1
     */
    public static function compareMagnitude(array $a, array $b): int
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

    /**
     * Directed square-root bound for a positive dyadic with a
     * significand of at most $precision bits. Scale the radicand
     * exactly, take its integer square root, and use the remainder
     * to decide whether the upper bound must be incremented.
     *
     * @param Dyadic $value Positive input with at most $precision significant bits.
     * @param positive-int $precision
     * @return Dyadic
     */
    public static function rootBound(array $value, int $precision, bool $upward): array
    {
        [, $bits, $exponent] = $value;
        // Express the exponent as 2h+r using its floor half and parity.
        // The offset from h also gives the exact radicand padding.
        $parity = $exponent & 1;
        $scaleOffset = $precision - 1 - intdiv(strlen($bits) - 1 + $parity, 2);
        $scale = ($exponent >> 1) - $scaleOffset;
        $bits .= str_repeat('0', 2 * $scaleOffset + $parity);
        if (strlen($bits) % 2 !== 0) {
            $bits = '0' . $bits;
        }

        // Restoring integer square root, consuming two binary digits
        // per iteration. If q is the partial root, the trial increment
        // for the next root bit is (2q+1)^2 - (2q)^2 = 4q+1.
        // Seed the restoring algorithm with the largest even-length
        // prefix fitting a positive native integer. Verify the native
        // square-root estimate with exact integer products before use.
        $length = strlen($bits);
        $prefixLength = min($length, PHP_INT_SIZE * 8 - 2);
        $prefix = (int) bindec(substr($bits, 0, $prefixLength));
        $seed = (int) sqrt((float) $prefix);
        while ($seed * $seed > $prefix) {
            --$seed;
        }
        while (($seed + 1) * ($seed + 1) <= $prefix) {
            ++$seed;
        }
        $root = decbin($seed);
        $remainder = decbin($prefix - $seed * $seed);
        for ($i = $prefixLength; $i < $length; $i += 2) {
            $remainder = UnsignedBinary::trim($remainder . substr($bits, $i, 2));
            $trial = UnsignedBinary::trim($root . '01');
            $root = UnsignedBinary::trim($root . '0');
            if (UnsignedBinary::compare($remainder, $trial) >= 0) {
                $remainder = UnsignedBinary::subtract($remainder, $trial);
                $root[strlen($root) - 1] = '1';
            }
        }

        if ($upward && $remainder !== '0') {
            $root = UnsignedBinary::add($root, '1');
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
     * @param positive-int $precision
     * @return Dyadic
     */
    public static function productBound(array $a, array $b, int $precision, bool $upward): array
    {
        [, $bits, $scale] = self::product($a, $b);
        $discard = strlen($bits) - $precision;
        if ($discard > 0) {
            $increment = $upward && strspn($bits, '0', $precision) !== $discard;
            $bits = substr($bits, 0, $precision);
            $scale += $discard;
            if ($increment) {
                $bits = UnsignedBinary::add($bits, '1');
            }
        }
        $trimmed = rtrim($bits, '0');
        if ($trimmed === '') {
            throw new \LogicException('Expected a positive power significand.');
        }
        return [1, $trimmed, $scale + strlen($bits) - strlen($trimmed)];
    }

    /**
     * Return an exact integral ratio only when it fits the native signed range.
     * The denominator must be positive and nonzero.
     * @param Dyadic $numerator
     * @param Dyadic $denominator
     */
    public static function tryIntegerQuotient(array $numerator, array $denominator): ?int
    {
        [$sign, $n, $nScale] = $numerator;
        [, $d, $dScale] = $denominator;
        if ($sign === 0) {
            return 0;
        }
        $limit = self::decompose($sign < 0 ? PHP_INT_MIN : PHP_INT_MAX);
        $limit[0] = 1;
        if (self::compareMagnitude([1, $n, $nScale], self::product($limit, $denominator)) > 0) {
            return null;
        }
        $shift = $nScale - $dScale;
        if ($shift >= 0) {
            $n .= str_repeat('0', $shift);
        } else {
            $d .= str_repeat('0', -$shift);
        }
        if ($d === '1') {
            $q = $n;
        } else {
            [$q, $r] = UnsignedBinary::divide($n, $d);
            if ($r !== '0') {
                return null;
            }
        }
        if ($sign < 0 && $q === '1' . str_repeat('0', PHP_INT_SIZE * 8 - 1)) {
            return PHP_INT_MIN;
        }
        return $sign * (int) bindec($q);
    }

    /**
     * Round the exact signed dyadic ratio once to binary64 nearest-even.
     * A nonzero positive denominator is required.
     * @param Dyadic $numerator
     * @param Dyadic $denominator
     */
    public static function quotient(array $numerator, array $denominator): float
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
            ? UnsignedBinary::compare($n, $d . str_repeat('0', $relative))
            : UnsignedBinary::compare($n . str_repeat('0', -$relative), $d);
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
            [$quotient, $remainder] = UnsignedBinary::divide($n, $d);
            // The chosen output grid bounds the quotient to 53 bits.
            $q = (float) bindec($quotient);
            $half = $remainder === '0' ? -1 : UnsignedBinary::compare($remainder . '0', $d);
        }
        if ($half > 0 || ($half === 0 && fmod($q, 2.0) !== 0.0)) {
            $q += 1.0;
        }
        $value = $q * (2.0 ** $scale);
        return $sign < 0 ? -$value : $value;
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
    public static function squareRoot(array $value, array $denominator = self::ONE, ?float $estimate = null): float
    {
        return self::roundedRoot($value, $denominator, 2, $estimate);
    }

    /**
     * Round the nonnegative exact dyadic ratio's square or cube root.
     * A native estimate is optional and must never affect the result.
     * @param Dyadic $value
     * @param Dyadic $denominator
     * @param 2|3 $degree
     */
    public static function roundedRoot(array $value, array $denominator, int $degree, ?float $estimate): float
    {
        if ($value[0] === 0) {
            return 0.0;
        }

        $unitDenominator = $denominator === self::ONE;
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

        // A native estimate only suggests a pair of neighbouring coefficients.
        // Exact midpoint comparisons certify the result on the selected grid.
        $step = 2.0 ** $scale;
        $guess = $estimate !== null && is_finite($estimate) && $estimate >= 0.0
            ? $estimate / $step
            : self::estimateRootCoefficient($value, $denominator, $degree, $exponent, $scale);
        $limit = 9_007_199_254_740_992.0;
        $lower = min($limit - 1.0, floor($guess));
        $above = self::rootRoundsAbove($lower, $scale, $degree, $value, $denominator);
        $direction = $above ? 1.0 : -1.0;
        for ($attempt = 0; $attempt < 3; ++$attempt) {
            $next = $lower + $direction;
            if ($next < 0.0 || $next >= $limit
                || self::rootRoundsAbove($next, $scale, $degree, $value, $denominator) !== $above) {
                return max($lower, $next) * $step;
            }
            $lower = $next;
        }

        // Smaller exact powers suffice to recover the floor when the seed
        // misses both neighbours. Keep the 53-bit coefficient exact on x86.
        $coefficient = 0.0;
        for ($bit = 52; $bit >= 0; --$bit) {
            $candidate = $coefficient + 2.0 ** $bit;
            $point = self::decompose($candidate);
            $point[2] += $scale;
            if (self::compareMagnitude(self::rootPower($point, $degree, $denominator), $value) <= 0) {
                $coefficient = $candidate;
            }
        }
        if (self::rootRoundsAbove($coefficient, $scale, $degree, $value, $denominator)) {
            $coefficient += 1.0;
        }

        return $coefficient * $step;
    }

    /**
     * Estimate the root coefficient on its output grid without converting
     * the unscaled ratio to binary64. The leading 53 bits of each operand
     * give a bounded approximation; only the exact bracketing checks in
     * roundedRoot may accept it. The residual exponent is between zero
     * and degree, even for ratios outside the finite binary64 range.
     *
     * @param Dyadic $value
     * @param Dyadic $denominator
     * @param 2|3 $degree
     */
    private static function estimateRootCoefficient(array $value, array $denominator, int $degree, int $exponent, int $scale): float
    {
        $n = substr($value[1], 0, 53);
        $d = substr($denominator[1], 0, 53);
        $mantissa = ((float) bindec($n) / (float) bindec($d))
            * 2.0 ** (strlen($d) - strlen($n));
        $residual = strlen($value[1]) + $value[2] - strlen($denominator[1]) - $denominator[2] - $degree * $exponent;
        $scaled = $mantissa * 2.0 ** $residual;
        $root = $degree === 2 ? sqrt($scaled) : $scaled ** (1.0 / 3.0);

        return $root * 2.0 ** ($exponent - $scale);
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

    /**
     * @param 2|3 $degree
     * @param Dyadic $value
     * @param Dyadic $denominator
     */
    private static function rootRoundsAbove(float $lower, int $scale, int $degree, array $value, array $denominator): bool
    {
        $coefficient = self::decompose($lower);
        // The exact midpoint contains 2q+1, potentially 54 bits.
        $midpoint = [
            1,
            UnsignedBinary::trim($coefficient[1] . str_repeat('0', $coefficient[2]) . '1'),
            $scale - 1,
        ];
        $power = self::rootPower($midpoint, $degree, $denominator);
        $comparison = self::compareMagnitude($value, $power);

        return $comparison > 0 || ($comparison === 0 && fmod($lower, 2.0) !== 0.0);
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
        return $denominator === self::ONE ? $power : self::product($power, $denominator);
    }
}
