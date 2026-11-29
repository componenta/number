<?php

declare(strict_types=1);

namespace Componenta\Number;

use Componenta\Number\Exception\InvalidNumberException;
use Componenta\Number\Exception\NumberDivisionByZeroException;
use Componenta\Number\Exception\NumberOverflowException;
use Componenta\Number\Internal\Binary64Arithmetic;
use Componenta\Number\Internal\FloatDecimalString;

final class Percentage
{
    private function __construct() {}

    /** Approximate signed percentage of a finite number.
     * @throws InvalidNumberException|NumberOverflowException
     */
    public static function of(float $value, float $percentage): float
    {
        FloatMath::requireFinite($value);
        FloatMath::requireFinite($percentage);
        if ($percentage === 100.0) {
            return $value;
        }
        if ($percentage === -100.0) {
            return -$value;
        }
        $result = abs($value) >= abs($percentage)
            ? ($value / 100.0) * $percentage : $value * ($percentage / 100.0);
        return self::recoverBoundary($result, $value, $percentage, 100.0);
    }

    /** Approximate part as a percentage of total.
     * @throws InvalidNumberException|NumberDivisionByZeroException|NumberOverflowException
     */
    public static function ratio(float $part, float $total): float
    {
        FloatMath::requireFinite($part);
        FloatMath::requireFinite($total);
        if ($total == 0.0) {
            throw new NumberDivisionByZeroException('Division by zero.');
        }
        $result = abs($part) <= PHP_FLOAT_MAX / 100.0
            ? ($part * 100.0) / $total : ($part / $total) * 100.0;
        return self::recoverBoundary($result, $part, 100.0, $total);
    }

    /**
     * Ordinary paths have two rounded binary64 operations. Near overflow,
     * the intermediate error can change whether the result is representable.
     * Near underflow, it can change the final subnormal rounding.
     */
    private static function recoverBoundary(float $result, float $a, float $b, float $divisor): float
    {
        $magnitude = abs($result);
        if ($magnitude >= PHP_FLOAT_MAX * (1.0 - 8.0 * PHP_FLOAT_EPSILON)
            || ($magnitude <= 2.0 * PHP_FLOAT_MIN && $a != 0.0 && $b != 0.0)) {
            $result = Binary64Arithmetic::multiplyDivide($a, $b, $divisor);
        }

        return FloatMath::finiteResult($result);
    }

    /**
     * Floors count * percentage / 100 using the shortest decimal representation
     * of the finite float, without rounding a near-boundary value up or down.
     * Requires 0 <= percentage <= 100 and a non-negative count.
     * @throws InvalidNumberException
     */
    public static function floorOf(int $count, float $percentage): int
    {
        if ($count < 0 || !is_finite($percentage) || $percentage < 0.0 || $percentage > 100.0) {
            throw new InvalidNumberException('Expected non-negative count and percentage in [0, 100].');
        }
        if ($count === 0 || $percentage === 0.0) {
            return 0;
        }

        if ($percentage === floor($percentage)) {
            $integer = (int) $percentage;

            return intdiv($count, 100) * $integer
                + intdiv(($count % 100) * $integer, 100);
        }

        // When the entire rounding-error interval lies strictly inside one
        // integer bucket, its floor is exact. This is not an epsilon added to
        // the result: uncertain cases always use the exact decimal path.
        // The conservative bound covers conversion of count to binary64,
        // decimal round-trip error, multiplication and division rounding.
        // The absolute floor of the bound also covers subnormal values.
        $approximate = ($count * $percentage) / 100.0;
        $floor = floor($approximate);
        $fraction = $approximate - $floor;
        $errorBound = max(1.0, $approximate) * (8.0 * PHP_FLOAT_EPSILON);

        if ($fraction > $errorBound && 1.0 - $fraction > $errorBound) {
            return (int) $floor;
        }

        [$digits, $decimalPlaces] = self::decimalRatio($percentage);

        // Prefer integer arithmetic when both coefficients fit and no
        // multiplication can overflow, even for a synthetic large Countable.
        $maxDigits = strlen((string) PHP_INT_MAX) - 1;

        if ($decimalPlaces <= $maxDigits && strlen($digits) <= $maxDigits) {
            $numerator = (int) $digits;
            $denominator = (int) str_pad('1', $decimalPlaces + 1, '0');

            if ($count <= intdiv(PHP_INT_MAX, $numerator)) {
                return intdiv($count * $numerator, $denominator);
            }

            $remainder = $count % $denominator;

            if ($remainder <= intdiv(PHP_INT_MAX, $numerator)) {
                return intdiv($count, $denominator) * $numerator
                    + intdiv($remainder * $numerator, $denominator);
            }
        }

        $left = (string) $count;
        $leftLength = strlen($left);
        $rightLength = strlen($digits);

        if ($leftLength + $rightLength <= $decimalPlaces) {
            return 0;
        }

        $product = array_fill(0, $leftLength + $rightLength, 0);

        for ($i = $leftLength - 1; $i >= 0; $i--) {
            for ($j = $rightLength - 1; $j >= 0; $j--) {
                $product[$i + $j + 1] += (ord($left[$i]) - 48) * (ord($digits[$j]) - 48);
            }
        }

        for ($i = count($product) - 1; $i > 0; $i--) {
            $product[$i - 1] += intdiv($product[$i], 10);
            $product[$i] %= 10;
        }

        $number = ltrim(implode('', $product), '0');
        $length = strlen($number) - $decimalPlaces;

        if ($length <= 0 || $number === '') {
            return 0;
        }

        return (int) substr($number, 0, $length);
    }

    /**
     * @return array{string, int} Decimal digits and denominator power of ten
     * including the division by one hundred.
     */
    private static function decimalRatio(float $percentage): array
    {
        // At 0 < percentage < 100, decimals with at most four fractional
        // digits are separated by at least 1e-4, vastly more than a float ULP.
        // An exact float round trip identifies the unique shortest decimal
        // at that scale; values one ULP away cannot take this path.
        $scale = 10;

        for ($places = 1; $places <= 4; $places++, $scale *= 10) {
            $numerator = (int) round($percentage * $scale);

            if ($numerator / $scale === $percentage) {
                return [(string) $numerator, $places + 2];
            }
        }

        // The remaining values use PHP's shortest round-trip decimal form.
        [$mantissa, $exponent] = explode('e', strtolower(FloatDecimalString::from($percentage)), 2) + [1 => '0'];
        $dot = strpos($mantissa, '.');
        $decimalPlaces = 2 + ($dot === false ? 0 : strlen($mantissa) - $dot - 1) - (int) $exponent;
        $digits = ltrim(str_replace('.', '', $mantissa), '0');
        $stripped = rtrim($digits, '0');
        $decimalPlaces -= strlen($digits) - strlen($stripped);

        return [$stripped, $decimalPlaces];
    }
}
