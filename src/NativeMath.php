<?php

declare(strict_types=1);

namespace Componenta\Number;

use Componenta\Number\Exception\NumberDivisionByZeroException;
use Componenta\Number\Exception\NumberOverflowException;
use Componenta\Number\Internal\Binary64Arithmetic;

/** Shared scalar arithmetic over finite native operands; omitted or null mode is Checked. */
final class NativeMath
{
    private function __construct() {}

    public static function add(int|float $a, int|float $b, ?NativeResultMode $mode = null): int|float
    {
        if ($mode === NativeResultMode::PreferInteger && is_int($a) !== is_int($b)) {
            [$a, $b] = self::normalizePair($a, $b);
        }
        if (is_int($a) && is_int($b)) {
            return IntegerMath::add($a, $b, $mode);
        }
        return self::needsExactArithmetic($a, $b)
            ? FloatMath::finiteResult(Binary64Arithmetic::addNative($a, $b))
            : FloatMath::add($a, $b);
    }

    public static function subtract(int|float $a, int|float $b, ?NativeResultMode $mode = null): int|float
    {
        if ($mode === NativeResultMode::PreferInteger && is_int($a) !== is_int($b)) {
            [$a, $b] = self::normalizePair($a, $b);
        }
        if (is_int($a) && is_int($b)) {
            return IntegerMath::subtract($a, $b, $mode);
        }
        return self::needsExactArithmetic($a, $b)
            ? FloatMath::finiteResult(Binary64Arithmetic::subtractNative($a, $b))
            : FloatMath::subtract($a, $b);
    }

    public static function multiply(int|float $a, int|float $b, ?NativeResultMode $mode = null): int|float
    {
        if (is_int($a) && is_int($b)) {
            return IntegerMath::multiply($a, $b, $mode);
        }
        if ($mode === NativeResultMode::PreferInteger && is_int($a) !== is_int($b)) {
            [$a, $b] = self::normalizePair($a, $b);
            if (is_int($a) && is_int($b)) {
                return IntegerMath::multiply($a, $b, $mode);
            }
        }
        return self::needsExactArithmetic($a, $b)
            ? FloatMath::finiteResult(Binary64Arithmetic::multiplyNative($a, $b))
            : FloatMath::multiply($a, $b);
    }

    /** Ordinary checked division returns float; integer-preferred division retains an exact native integer quotient. */
    public static function divide(int|float $a, int|float $b, ?NativeResultMode $mode = null): int|float
    {
        if ($mode === NativeResultMode::PreferInteger) {
            if (is_int($a) !== is_int($b)) {
                [$a, $b] = self::normalizePair($a, $b);
            }
            if (is_int($a) && is_int($b)) {
                if ($b === 0) {
                    throw new NumberDivisionByZeroException('Division by zero.');
                }

                // PHP's integer division operator retains an int for an
                // exact representable quotient. Its float result is exact
                // to nearest-even only if neither operand loses bits on
                // conversion to binary64. Both finite integer operands
                // guarantee that the nonzero-divisor ratio is finite.
                $result = $a / $b;
                return is_int($result) || !self::needsExactArithmetic($a, $b)
                    ? $result
                    : Binary64Arithmetic::divideNative($a, $b);
            }
        }
        if (self::needsExactArithmetic($a, $b)) {
            if ($b == 0) {
                throw new NumberDivisionByZeroException('Division by zero.');
            }
            return FloatMath::finiteResult(Binary64Arithmetic::divideNative($a, $b));
        }
        return FloatMath::divide($a, $b);
    }

    /** Truncated quotient remainder, with the dividend's sign. */
    public static function remainder(int|float $a, int|float $b, ?NativeResultMode $mode = null): int|float
    {
        if ($mode === NativeResultMode::PreferInteger && is_int($a) !== is_int($b)) {
            [$a, $b] = self::normalizePair($a, $b);
        }
        if (is_int($a) && is_int($b)) {
            return IntegerMath::remainder($a, $b);
        }
        if (self::needsExactArithmetic($a, $b)) {
            if ($b == 0) {
                throw new NumberDivisionByZeroException('Division by zero.');
            }
            return Binary64Arithmetic::remainderNative($a, $b);
        }
        return FloatMath::remainder($a, $b);
    }

    /**
     * Multiply a represented native value by the exact decimal power 10^exponent.
     * Negative exponents divide. A float input retains float representation.
     * Integer inputs use checked multiplication by default; PreferInteger
     * admits finite promotion and retains an exact integral quotient.
     *
     * @throws NumberOverflowException
     */
    public static function scaleByPowerOfTen(int|float $value, int $exponent, ?NativeResultMode $mode = null): int|float
    {
        if (is_float($value)) {
            FloatMath::requireFinite($value);
            // The scaling factor is conceptual, not a second native operand.
            $mode = NativeResultMode::Checked;
        }
        if ($exponent === 0 || $value == 0) {
            return is_int($value) && $exponent < 0 && $mode !== NativeResultMode::PreferInteger
                ? 0.0
                : $value;
        }

        // Even the least nonzero binary64 times 10^632 overflows;
        // even the greatest finite magnitude divided by 10^632 rounds to zero.
        // Check before abs() to handle PHP_INT_MIN without narrowing it.
        if ($exponent >= 632) {
            throw new NumberOverflowException('Scaled value exceeds the finite range.');
        }
        if ($exponent <= -632) {
            return $value < 0 ? -0.0 : 0.0;
        }

        $power = abs($exponent);
        $fitsNative = $power < strlen((string) PHP_INT_MAX);
        if (is_int($value) && $exponent > 0 && !$fitsNative && $mode !== NativeResultMode::PreferInteger) {
            throw new NumberOverflowException('Integer result exceeds native range.');
        }

        // Powers of ten through 10^22 are exactly representable in binary64.
        // Use the ordinary shared arithmetic when the factor is exact.
        if ($power <= 22) {
            $factor = $fitsNative ? 10 ** $power : (float) ('1e' . $power);
            return $exponent > 0
                ? self::multiply($value, $factor, $mode)
                : self::divide($value, $factor, $mode);
        }

        // A nonzero integer scaled by a positive power this large cannot
        // fit int; a negative power cannot yield an exact nonzero integer.
        return FloatMath::finiteResult(Binary64Arithmetic::scaleDecimalPower($value, $exponent));
    }

    /** Round the exact product/quotient only once, without an overflowing intermediate. */
    public static function multiplyDivide(int|float $a, int|float $b, int|float $divisor, ?NativeResultMode $mode = null): int|float
    {
        foreach ([$a, $b, $divisor] as $operand) {
            if (is_float($operand)) {
                FloatMath::requireFinite($operand);
            }
        }
        if ($divisor == 0) {
            throw new NumberDivisionByZeroException('Division by zero.');
        }
        if ($mode === NativeResultMode::PreferInteger && (is_int($a) || is_int($b) || is_int($divisor))) {
            $a = is_int($a) ? $a : NumberParser::tryParseInt($a) ?? $a;
            $b = is_int($b) ? $b : NumberParser::tryParseInt($b) ?? $b;
            $divisor = is_int($divisor) ? $divisor : NumberParser::tryParseInt($divisor) ?? $divisor;
        }
        $integral = is_int($a) && is_int($b) && is_int($divisor);
        if ($integral) {
            // The native operator returns float on integer overflow.
            $product = IntegerMath::tryNativeResult($a * $b);
            if ($product !== null) {
                return self::divide($product, $divisor, $mode);
            }
            // Discard the overflowing probe. The exact final ratio may fit.
        }
        $result = Binary64Arithmetic::multiplyDivide(
            $a, $b, $divisor, $mode === NativeResultMode::PreferInteger && $integral,
        );
        return is_int($result) ? $result : FloatMath::finiteResult($result);
    }

    public static function round(int|float $value, int $precision = 0, \RoundingMode $rounding = \RoundingMode::HalfAwayFromZero, ?NativeResultMode $mode = null): int|float
    {
        return is_int($value)
            ? IntegerMath::round($value, $precision, $rounding, $mode)
            : FloatMath::round($value, $precision, $rounding);
    }

    /** @return array{int|float, int|float} */
    private static function normalizePair(int|float $a, int|float $b): array
    {
        // Only mixed pairs reach this path; the existing int needs no parsing.
        return is_int($a)
            ? [$a, NumberParser::tryParseInt($b) ?? $b]
            : [NumberParser::tryParseInt($a) ?? $a, $b];
    }

    private static function needsExactArithmetic(int|float $a, int|float $b): bool
    {
        // Every integer in [-2^53, 2^53] is exactly representable; on
        // 32-bit this covers every integer. Probe only larger native ints.
        if (!(is_int($a) && ($a < -9_007_199_254_740_992 || $a > 9_007_199_254_740_992) && Binary64Arithmetic::losesIntegerPrecision($a))
            && !(is_int($b) && ($b < -9_007_199_254_740_992 || $b > 9_007_199_254_740_992) && Binary64Arithmetic::losesIntegerPrecision($b))) {
            return false;
        }
        if (is_float($a)) {
            FloatMath::requireFinite($a);
        }
        if (is_float($b)) {
            FloatMath::requireFinite($b);
        }
        return true;
    }
}
