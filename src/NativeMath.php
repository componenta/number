<?php

declare(strict_types=1);

namespace Componenta\Number;

use Componenta\Number\Exception\NumberDivisionByZeroException;
use Componenta\Number\Internal\Binary64Arithmetic;
use Componenta\Number\Internal\DyadicArithmetic;

/** Shared scalar arithmetic over the original finite native operands. */
final class NativeMath
{
    private function __construct() {}

    public static function add(int|float $a, int|float $b, NativeResultMode $mode = NativeResultMode::Checked): int|float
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

    public static function subtract(int|float $a, int|float $b, NativeResultMode $mode = NativeResultMode::Checked): int|float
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

    public static function multiply(int|float $a, int|float $b, NativeResultMode $mode = NativeResultMode::Checked): int|float
    {
        if ($mode === NativeResultMode::PreferInteger && is_int($a) !== is_int($b)) {
            [$a, $b] = self::normalizePair($a, $b);
        }
        if (is_int($a) && is_int($b)) {
            return IntegerMath::multiply($a, $b, $mode);
        }
        return self::needsExactArithmetic($a, $b)
            ? FloatMath::finiteResult(Binary64Arithmetic::multiplyNative($a, $b))
            : FloatMath::multiply($a, $b);
    }

    /** Ordinary checked division returns float; integer-preferred division retains an exact native integer quotient. */
    public static function divide(int|float $a, int|float $b, NativeResultMode $mode = NativeResultMode::Checked): int|float
    {
        if ($mode === NativeResultMode::PreferInteger) {
            if (is_int($a) !== is_int($b)) {
                [$a, $b] = self::normalizePair($a, $b);
            }
            if (is_int($a) && is_int($b) && IntegerMath::remainder($a, $b) === 0) {
                return IntegerMath::divide($a, $b, $mode);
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
    public static function remainder(int|float $a, int|float $b, NativeResultMode $mode = NativeResultMode::Checked): int|float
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

    /** Round the exact product/quotient only once, without an overflowing intermediate. */
    public static function multiplyDivide(int|float $a, int|float $b, int|float $divisor, NativeResultMode $mode = NativeResultMode::Checked): int|float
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
            $product = self::exactNativeInteger($a * $b);
            if ($product !== null) {
                return self::divide($product, $divisor, $mode);
            }
            // Discard the overflowing probe. The exact final ratio may fit.
        }
        if ($a == 0 || $b == 0) {
            // At least one operand is zero; preserve the floating zero sign.
            return ((float) $a * (float) $b) / (float) $divisor;
        }
        $numerator = DyadicArithmetic::product(DyadicArithmetic::decompose($a), DyadicArithmetic::decompose($b));
        $denominator = DyadicArithmetic::decompose($divisor);
        if ($denominator[0] < 0) {
            $numerator = DyadicArithmetic::negate($numerator);
            $denominator = DyadicArithmetic::negate($denominator);
        }
        if ($mode === NativeResultMode::PreferInteger && $integral) {
            $integer = DyadicArithmetic::tryIntegerQuotient($numerator, $denominator);
            if ($integer !== null) {
                return $integer;
            }
        }
        return FloatMath::finiteResult(DyadicArithmetic::quotient($numerator, $denominator));
    }

    public static function round(int|float $value, int $precision = 0, \RoundingMode $rounding = \RoundingMode::HalfAwayFromZero, NativeResultMode $mode = NativeResultMode::Checked): int|float
    {
        return is_int($value)
            ? IntegerMath::round($value, $precision, $rounding, $mode)
            : FloatMath::round($value, $precision, $rounding);
    }

    /** Do not narrow a rounded float produced by overflowing native arithmetic. */
    private static function exactNativeInteger(int|float $result): ?int
    {
        return is_int($result) ? $result : null;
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
        if (!Binary64Arithmetic::losesIntegerPrecision($a) && !Binary64Arithmetic::losesIntegerPrecision($b)) {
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
