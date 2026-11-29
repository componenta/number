<?php

declare(strict_types=1);

namespace Componenta\Number;

use Componenta\Number\Exception\InvalidNumberException;
use Componenta\Number\Exception\NumberDivisionByZeroException;
use Componenta\Number\Exception\NumberDomainException;
use Componenta\Number\Exception\NumberOverflowException;
use Componenta\Number\Internal\DecimalRounding;
use Componenta\Number\Internal\Binary64Arithmetic;
use Componenta\Number\Internal\NumericValueComparator;

/** Approximate, finite binary64 arithmetic. Underflow and ordinary rounding are permitted. */
final class FloatMath
{
    private function __construct() {}

    /** @throws InvalidNumberException */
    public static function requireFinite(float $value): float
    {
        if (!is_finite($value)) {
            throw new InvalidNumberException('Expected a finite float.');
        }
        return $value;
    }

    /** @throws NumberOverflowException|NumberDomainException */
    public static function finiteResult(float $value): float
    {
        if (is_nan($value)) {
            throw new NumberDomainException('Operation is outside the real-number domain.');
        }
        if (!is_finite($value)) {
            throw new NumberOverflowException('Result exceeds the finite float range.');
        }
        return $value;
    }

    /** @throws InvalidNumberException|NumberOverflowException */
    public static function add(float $a, float $b): float
    {
        return self::finiteResult(self::requireFinite($a) + self::requireFinite($b));
    }

    /** @throws InvalidNumberException|NumberOverflowException */
    public static function subtract(float $a, float $b): float
    {
        return self::finiteResult(self::requireFinite($a) - self::requireFinite($b));
    }

    /** @throws InvalidNumberException|NumberOverflowException */
    public static function multiply(float $a, float $b): float
    {
        return self::finiteResult(self::requireFinite($a) * self::requireFinite($b));
    }

    /** @throws InvalidNumberException|NumberDivisionByZeroException|NumberOverflowException */
    public static function divide(float $a, float $b): float
    {
        self::requireFinite($a);
        self::requireFinite($b);
        if ($b == 0.0) {
            throw new NumberDivisionByZeroException('Division by zero.');
        }
        return self::finiteResult($a / $b);
    }

    /** @throws InvalidNumberException|NumberDivisionByZeroException */
    public static function remainder(float $a, float $b): float
    {
        self::requireFinite($a);
        self::requireFinite($b);
        if ($b == 0.0) {
            throw new NumberDivisionByZeroException('Division by zero.');
        }
        return fmod($a, $b);
    }

    /** @throws InvalidNumberException|NumberDomainException */
    public static function sqrt(float $value): float
    {
        self::requireFinite($value);
        if ($value < 0.0) {
            throw new NumberDomainException('Square root requires a non-negative value.');
        }
        return sqrt($value);
    }

    /** @throws InvalidNumberException */
    public static function cbrt(float $value): float
    {
        self::requireFinite($value);
        if ($value == 0.0) {
            return $value;
        }
        // Raising an extreme magnitude directly to the rounded exponent
        // 1/3 amplifies its exponent error. Scale by an exact power of two
        // first so the magnitude passed to pow() is close to one.
        // The clamps keep 2^(3k) finite and nonzero for every binary64.
        $absolute = abs($value);
        $k = max(-358, min(341, (int) floor(log($absolute, 2.0) / 3.0)));
        $scaled = $absolute / (2.0 ** (3 * $k));
        $magnitude = pow($scaled, 1.0 / 3.0) * (2.0 ** $k);

        return $value < 0.0 ? -$magnitude : $magnitude;
    }

    /** @throws InvalidNumberException|NumberDomainException|NumberDivisionByZeroException|NumberOverflowException */
    public static function power(float $base, int|float $exponent): float
    {
        self::requireFinite($base);
        if (is_float($exponent)) {
            self::requireFinite($exponent);
        }
        if ($base == 0.0 && $exponent < 0) {
            throw new NumberDivisionByZeroException('Zero cannot have a negative exponent.');
        }

        if (!is_int($exponent) && floor($exponent) !== $exponent) {
            $magnitude = pow($base, $exponent);
            // All finite binary64 exponents are exact dyadic numbers.
            // Keep the specialized half-integer path; recover other
            // fractional powers from outward-rounded root intervals.
            if ($base > 0.0 && $base !== 1.0 && self::needsExactPower($magnitude)) {
                $magnitude = floor(2.0 * $exponent) === 2.0 * $exponent
                    ? Binary64Arithmetic::halfIntegerPower($base, $exponent)
                    : Binary64Arithmetic::fractionalPower($base, $exponent);
            }
            return self::finiteResult($magnitude);
        }

        $absolute = abs($base);
        $negative = ($base < 0.0 || ($base == 0.0 && fdiv(1.0, $base) < 0.0))
            && (is_int($exponent) ? $exponent % 2 !== 0 : fmod($exponent, 2.0) !== 0.0);

        if ($absolute === 0.0 || $absolute === 1.0) {
            $magnitude = pow($absolute, $exponent);
        } elseif (is_int($exponent) && ($exponent > 9_007_199_254_740_992 || $exponent < -9_007_199_254_740_992)) {
            // Preserve all native integer exponent bits.
            $magnitude = Binary64Arithmetic::integerPower($absolute, $exponent);
        } else {
            $magnitude = pow($absolute, $exponent);
            // libm can round a nonzero subnormal to zero or misclassify
            // overflow even for small integer exponents. Recover before
            // interpreting an infinite or zero result. Use the entire
            // highest binary exponent binade, rather than a narrow ULP
            // guard that depends on the platform's libm error.
            if (self::needsExactPower($magnitude)) {
                $magnitude = Binary64Arithmetic::integerPower($absolute, $exponent);
            }
        }

        return self::finiteResult($negative ? -$magnitude : $magnitude);
    }

    private static function needsExactPower(float $magnitude): bool
    {
        return $magnitude <= 2.0 * PHP_FLOAT_MIN || $magnitude >= PHP_FLOAT_MAX * 0.5;
    }

    /**
     * Round the shortest round-trip decimal representation of a finite float,
     * then convert the result back to binary64. This supports subnormal values
     * and detects decimal rounding overflow instead of silently returning zero
     * or the unrounded input at extreme precisions.
     * @throws InvalidNumberException|NumberOverflowException
     */
    public static function round(float $value, int $precision = 0, \RoundingMode $mode = \RoundingMode::HalfAwayFromZero): float
    {
        self::requireFinite($value);
        if ($value == 0.0) {
            return $value;
        }

        $normalized = NumericValueComparator::normalize($value)
            ?? throw new \LogicException('Unable to normalize a finite float.');
        [$sign, $digits, , [$scaleSign, $scaleMagnitude]] = $normalized;
        // Finite binary64 values have a bounded decimal exponent.
        $scale = $scaleSign * (int) $scaleMagnitude;
        if ($precision >= -$scale) {
            return $value;
        }

        $length = strlen($digits);
        $discard = $precision < -$scale - $length ? $length + 1 : -$scale - $precision;
        if ($digits === '' || $discard < 1) {
            throw new \LogicException('Invalid rounding coefficient.');
        }
        $quotient = DecimalRounding::coefficient($digits, $discard, $sign < 0, $mode);
        if ($quotient === '0') {
            return $sign < 0 ? -0.0 : 0.0;
        }
        if ($precision < -308) {
            throw new NumberOverflowException('Rounded float exceeds the finite range.');
        }

        return self::finiteResult((float) (($sign < 0 ? '-' : '') . $quotient . 'e' . (-$precision)));
    }

    /** Absolute tolerance >= 0; relative tolerance in [0, 1].
     * @throws InvalidNumberException
     */
    public static function isApproximatelyEqual(
        float $a,
        float $b,
        float $absoluteTolerance = 0.0,
        float $relativeTolerance = 1e-12,
    ): bool {
        self::requireFinite($a);
        self::requireFinite($b);
        self::requireFinite($absoluteTolerance);
        self::requireFinite($relativeTolerance);
        if ($absoluteTolerance < 0.0 || $relativeTolerance < 0.0 || $relativeTolerance > 1.0) {
            throw new InvalidNumberException('Invalid absolute or relative tolerance.');
        }
        if ($a === $b) {
            return true;
        }
        $difference = abs($a - $b);
        if ($difference < $absoluteTolerance) {
            return true;
        }
        if (!is_finite($difference)) {
            return false;
        }

        $allowed = max(abs($a), abs($b)) * $relativeTolerance;
        if ($difference < $allowed) {
            return true;
        }
        if ($difference !== $absoluteTolerance && $difference !== $allowed) {
            return false;
        }

        // Nearest-even rounding is monotone. Distinct rounded values
        // determine the exact ordering; equal rounded thresholds may hide
        // either ordering and require comparison of the represented values.
        return Binary64Arithmetic::isWithinTolerance($a, $b, $absoluteTolerance, $relativeTolerance);
    }

    /** Interpolation within [0, 1], rounded once to nearest-even.
     * @throws InvalidNumberException|NumberDomainException
     */
    public static function lerp(float $start, float $end, float $position): float
    {
        self::requireFinite($start);
        self::requireFinite($end);
        self::requireFinite($position);
        if ($position < 0.0 || $position > 1.0) {
            throw new NumberDomainException('Interpolation position must be in [0, 1].');
        }
        if ($position === 0.0) {
            return $start;
        }
        if ($position === 1.0) {
            return $end;
        }
        if ($start === $end) {
            return $start;
        }

        return Binary64Arithmetic::lerp($start, $end, $position);
    }

    /** Maps an inclusive, strictly increasing source interval to either target direction.
     * @throws InvalidNumberException|NumberDomainException
     */
    public static function map(float $value, float $fromMin, float $fromMax, float $toMin, float $toMax): float
    {
        foreach ([$value, $fromMin, $fromMax, $toMin, $toMax] as $number) {
            self::requireFinite($number);
        }
        if ($fromMin >= $fromMax || $value < $fromMin || $value > $fromMax) {
            throw new NumberDomainException('Expected a value inside a non-degenerate source interval.');
        }
        if ($value === $fromMin) {
            return $toMin;
        }
        if ($value === $fromMax) {
            return $toMax;
        }
        if ($fromMin === $toMin && $fromMax === $toMax) {
            return $value;
        }
        if ($toMin === $toMax) {
            // Retain the selected endpoint's sign when both targets are zero.
            return $value - $fromMin <= $fromMax - $value ? $toMin : $toMax;
        }

        // Evaluating the exact represented affine expression avoids both
        // catastrophic cancellation and double rounding in ordinary ranges.
        // A convex combination of finite endpoints cannot overflow.
        return Binary64Arithmetic::map($value, $fromMin, $fromMax, $toMin, $toMax);
    }

    /** Euclidean distance; exact boundary recovery avoids false overflow.
     * @throws InvalidNumberException|NumberOverflowException
     */
    public static function distance2D(float $x1, float $y1, float $x2, float $y2): float
    {
        self::requireFinite($x1);
        self::requireFinite($y1);
        self::requireFinite($x2);
        self::requireFinite($y2);
        $result = hypot($x2 - $x1, $y2 - $y1);

        return self::needsExactDistance($result)
            ? self::finiteResult(Binary64Arithmetic::distance([[$x1, $x2], [$y1, $y2]]))
            : self::finiteResult($result);
    }

    /** Euclidean distance in three dimensions; rounds only once at sensitive boundaries.
     * @throws InvalidNumberException|NumberOverflowException
     */
    public static function distance3D(float $x1, float $y1, float $z1, float $x2, float $y2, float $z2): float
    {
        // Validate every input before a coordinate operation can overflow.
        self::requireFinite($x1);
        self::requireFinite($y1);
        self::requireFinite($z1);
        self::requireFinite($x2);
        self::requireFinite($y2);
        self::requireFinite($z2);
        $result = hypot(hypot($x2 - $x1, $y2 - $y1), $z2 - $z1);

        return self::needsExactDistance($result)
            ? self::finiteResult(Binary64Arithmetic::distance([[$x1, $x2], [$y1, $y2], [$z1, $z2]]))
            : self::finiteResult($result);
    }

    private static function needsExactDistance(float $result): bool
    {
        // Coordinate differences, hypot and (in 3D) the second hypot can
        // each round. Conservatively recover near the two finite limits.
        return $result >= PHP_FLOAT_MAX * (1.0 - 8.0 * PHP_FLOAT_EPSILON)
            || ($result > 0.0 && $result <= 2.0 * PHP_FLOAT_MIN);
    }
}
