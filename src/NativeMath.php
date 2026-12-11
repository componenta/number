<?php

declare(strict_types=1);

namespace Componenta\Number;

use Componenta\Number\Exception\NumberDivisionByZeroException;
use Componenta\Number\Exception\NumberOverflowException;
use Componenta\Number\Internal\Binary64Arithmetic;
use Componenta\Number\Internal\DecimalRounding;
use Componenta\Number\Internal\DyadicArithmetic;

/** Shared scalar arithmetic over the original finite native operands. */
final class NativeMath
{
    private function __construct() {}

    public static function add(int|float $a, int|float $b, NativeResultMode $mode = NativeResultMode::Checked): int|float
    {
        if ($mode === NativeResultMode::Promoting && is_int($a) !== is_int($b)) {
            [$a, $b] = self::normalizePair($a, $b);
        }
        if (is_int($a) && is_int($b)) {
            try {
                return IntegerMath::checkedAdd($a, $b);
            } catch (NumberOverflowException $failure) {
                if ($mode === NativeResultMode::Checked) {
                    throw $failure;
                }
                return FloatMath::finiteResult(Binary64Arithmetic::addNative($a, $b));
            }
        }
        return self::needsExactArithmetic($a, $b)
            ? FloatMath::finiteResult(Binary64Arithmetic::addNative($a, $b))
            : FloatMath::add($a, $b);
    }

    public static function subtract(int|float $a, int|float $b, NativeResultMode $mode = NativeResultMode::Checked): int|float
    {
        if ($mode === NativeResultMode::Promoting && is_int($a) !== is_int($b)) {
            [$a, $b] = self::normalizePair($a, $b);
        }
        if (is_int($a) && is_int($b)) {
            try {
                return IntegerMath::checkedSubtract($a, $b);
            } catch (NumberOverflowException $failure) {
                if ($mode === NativeResultMode::Checked) {
                    throw $failure;
                }
                return FloatMath::finiteResult(Binary64Arithmetic::subtractNative($a, $b));
            }
        }
        return self::needsExactArithmetic($a, $b)
            ? FloatMath::finiteResult(Binary64Arithmetic::subtractNative($a, $b))
            : FloatMath::subtract($a, $b);
    }

    public static function multiply(int|float $a, int|float $b, NativeResultMode $mode = NativeResultMode::Checked): int|float
    {
        if ($mode === NativeResultMode::Promoting && is_int($a) !== is_int($b)) {
            [$a, $b] = self::normalizePair($a, $b);
        }
        if (is_int($a) && is_int($b)) {
            try {
                return IntegerMath::checkedMultiply($a, $b);
            } catch (NumberOverflowException $failure) {
                if ($mode === NativeResultMode::Checked) {
                    throw $failure;
                }
                return FloatMath::finiteResult(Binary64Arithmetic::multiplyNative($a, $b));
            }
        }
        return self::needsExactArithmetic($a, $b)
            ? FloatMath::finiteResult(Binary64Arithmetic::multiplyNative($a, $b))
            : FloatMath::multiply($a, $b);
    }

    /** Ordinary checked division returns float; promoting division retains an exact native integer quotient. */
    public static function divide(int|float $a, int|float $b, NativeResultMode $mode = NativeResultMode::Checked): int|float
    {
        if ($mode === NativeResultMode::Promoting) {
            if (is_int($a) !== is_int($b)) {
                [$a, $b] = self::normalizePair($a, $b);
            }
            if (is_int($a) && is_int($b) && IntegerMath::remainder($a, $b) === 0) {
                try {
                    return IntegerMath::divide($a, $b);
                } catch (NumberOverflowException) {
                    return FloatMath::finiteResult(Binary64Arithmetic::divideNative($a, $b));
                }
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
        if ($mode === NativeResultMode::Promoting && is_int($a) !== is_int($b)) {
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
        if ($mode === NativeResultMode::Promoting && (is_int($a) || is_int($b) || is_int($divisor))) {
            $a = NumberParser::tryParseInt($a) ?? $a;
            $b = NumberParser::tryParseInt($b) ?? $b;
            $divisor = NumberParser::tryParseInt($divisor) ?? $divisor;
        }
        $integral = is_int($a) && is_int($b) && is_int($divisor);
        if ($integral) {
            try {
                $product = IntegerMath::checkedMultiply($a, $b);
                return self::divide($product, $divisor, $mode);
            } catch (NumberOverflowException) {
                // The exact final ratio may fit even if the product does not.
            }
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
        if ($mode === NativeResultMode::Promoting && $integral) {
            $integer = DyadicArithmetic::tryIntegerQuotient($numerator, $denominator);
            if ($integer !== null) {
                return $integer;
            }
        }
        return FloatMath::finiteResult(DyadicArithmetic::quotient($numerator, $denominator));
    }

    public static function round(int|float $value, int $precision = 0, \RoundingMode $rounding = \RoundingMode::HalfAwayFromZero, NativeResultMode $mode = NativeResultMode::Checked): int|float
    {
        if (is_float($value)) {
            return FloatMath::round($value, $precision, $rounding);
        }
        try {
            return IntegerMath::round($value, $precision, $rounding);
        } catch (NumberOverflowException $failure) {
            if ($mode === NativeResultMode::Checked || $precision < -308) {
                throw $failure;
            }
            // Use the same exact rounded coefficient, not a rounded input float.
            $coefficient = DecimalRounding::integerCoefficient($value, $precision, $rounding);
            return FloatMath::finiteResult((float) ($coefficient . 'e' . (-$precision)));
        }
    }

    /** @return array{int|float, int|float} */
    private static function normalizePair(int|float $a, int|float $b): array
    {
        return [NumberParser::tryParseInt($a) ?? $a, NumberParser::tryParseInt($b) ?? $b];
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
