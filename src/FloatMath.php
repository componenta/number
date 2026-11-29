<?php

declare(strict_types=1);

namespace Componenta\Number;

use Componenta\Number\Exception\InvalidNumberException;
use Componenta\Number\Exception\NumberDivisionByZeroException;
use Componenta\Number\Exception\NumberDomainException;
use Componenta\Number\Exception\NumberOverflowException;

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

    public static function add(float $a, float $b): float
    {
        return self::finiteResult(self::requireFinite($a) + self::requireFinite($b));
    }

    public static function subtract(float $a, float $b): float
    {
        return self::finiteResult(self::requireFinite($a) - self::requireFinite($b));
    }

    public static function multiply(float $a, float $b): float
    {
        return self::finiteResult(self::requireFinite($a) * self::requireFinite($b));
    }

    public static function divide(float $a, float $b): float
    {
        self::requireFinite($a);
        self::requireFinite($b);
        if ($b == 0.0) {
            throw new NumberDivisionByZeroException('Division by zero.');
        }
        return self::finiteResult($a / $b);
    }

    public static function remainder(float $a, float $b): float
    {
        self::requireFinite($a);
        self::requireFinite($b);
        if ($b == 0.0) {
            throw new NumberDivisionByZeroException('Division by zero.');
        }
        return fmod($a, $b);
    }

    public static function sqrt(float $value): float
    {
        self::requireFinite($value);
        if ($value < 0.0) {
            throw new NumberDomainException('Square root requires a non-negative value.');
        }
        return sqrt($value);
    }

    public static function cbrt(float $value): float
    {
        self::requireFinite($value);
        if ($value == 0.0) {
            return $value;
        }
        $magnitude = pow(abs($value), 1.0 / 3.0);
        return $value < 0.0 ? -$magnitude : $magnitude;
    }

    public static function power(float $base, float $exponent): float
    {
        self::requireFinite($base);
        self::requireFinite($exponent);
        if ($base == 0.0 && $exponent < 0.0) {
            throw new NumberDivisionByZeroException('Zero cannot have a negative exponent.');
        }
        return self::finiteResult(pow($base, $exponent));
    }

    public static function round(float $value, int $precision = 0, \RoundingMode $mode = \RoundingMode::HalfAwayFromZero): float
    {
        return self::finiteResult(round(self::requireFinite($value), $precision, $mode));
    }

    /** Absolute tolerance >= 0; relative tolerance in [0, 1]. */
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
        if ($difference <= $absoluteTolerance) {
            return true;
        }
        // With relative tolerance <= 1, overflowing differences cannot match.
        if (!is_finite($difference) || $relativeTolerance === 0.0) {
            return false;
        }
        return $difference <= max(abs($a), abs($b)) * $relativeTolerance;
    }

    /** Interpolation within [0, 1], with exact endpoint selection. */
    public static function lerp(float $start, float $end, float $position): float
    {
        self::requireFinite($start);
        self::requireFinite($end);
        self::requireFinite($position);
        if ($position < 0.0 || $position > 1.0) {
            throw new NumberDomainException('Interpolation position must be in [0, 1].');
        }
        if ($position === 0.0 || $start === $end) {
            return $start;
        }
        if ($position === 1.0) {
            return $end;
        }
        if (($start < 0.0) !== ($end < 0.0)) {
            return self::finiteResult((1.0 - $position) * $start + $position * $end);
        }
        return min(max($start, $end), max(min($start, $end), $start + ($end - $start) * $position));
    }

    /** Maps an inclusive, strictly increasing source interval to either target direction. */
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
        $width = $fromMax - $fromMin;
        $position = is_finite($width)
            ? ($value - $fromMin) / $width
            : ($value * 0.5 - $fromMin * 0.5) / ($fromMax * 0.5 - $fromMin * 0.5);
        return self::lerp($toMin, $toMax, $position);
    }

    public static function distance2D(float $x1, float $y1, float $x2, float $y2): float
    {
        return self::finiteResult(hypot(self::subtract($x2, $x1), self::subtract($y2, $y1)));
    }

    public static function distance3D(float $x1, float $y1, float $z1, float $x2, float $y2, float $z2): float
    {
        return self::finiteResult(hypot(self::distance2D($x1, $y1, $x2, $y2), self::subtract($z2, $z1)));
    }
}
