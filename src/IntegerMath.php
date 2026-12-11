<?php

declare(strict_types=1);

namespace Componenta\Number;

use Componenta\Number\Exception\NumberOverflowException;
use Componenta\Number\Exception\NumberDomainException;
use Componenta\Number\Exception\NumberDivisionByZeroException;
use Componenta\Number\Internal\DecimalRounding;
use Componenta\Number\Internal\Binary64Arithmetic;

/** Arithmetic on native signed integers. Null/omitted or Checked is strict; promotion is explicit. */
final class IntegerMath
{
    private function __construct() {}

    /**
     * @return ($mode is NativeResultMode::PreferInteger ? int|float : int)
     * @throws NumberOverflowException
     */
    public static function add(int $a, int $b, ?NativeResultMode $mode = null): int|float
    {
        // Subtract only a nonnegative amount from MAX, or a negative
        // amount from MIN. Both bounds stay inside the native integer range.
        if ($b >= 0 ? $a > PHP_INT_MAX - $b : $a < PHP_INT_MIN - $b) {
            return self::finishOverflow($a, $b, $mode, 'add');
        }
        return $a + $b;
    }

    /**
     * @return ($mode is NativeResultMode::PreferInteger ? int|float : int)
     * @throws NumberOverflowException
     */
    public static function subtract(int $a, int $b, ?NativeResultMode $mode = null): int|float
    {
        // Adding the subtrahend to the appropriate signed bound is safe,
        // even for PHP_INT_MIN. Never negate the subtrahend first.
        if ($b >= 0 ? $a < PHP_INT_MIN + $b : $a > PHP_INT_MAX + $b) {
            return self::finishOverflow($a, $b, $mode, 'subtract');
        }
        return $a - $b;
    }

    /**
     * @return ($mode is NativeResultMode::PreferInteger ? int|float : int)
     * @throws NumberOverflowException
     */
    public static function multiply(int $a, int $b, ?NativeResultMode $mode = null): int|float
    {
        return self::tryNativeResult($a * $b)
            ?? self::finishOverflow($a, $b, $mode, 'multiply');
    }

    /** @throws NumberOverflowException */
    public static function negate(int $value): int
    {
        return self::checked(-$value);
    }

    /** @throws NumberOverflowException */
    public static function abs(int $value): int
    {
        return $value < 0 ? self::negate($value) : $value;
    }

    /** @throws NumberDomainException|NumberOverflowException */
    public static function checkedPower(int $base, int $exponent): int
    {
        if ($exponent < 0) {
            throw new NumberDomainException('Integer exponent must be non-negative.');
        }
        $result = 1;
        while ($exponent !== 0) {
            if (($exponent & 1) === 1) {
                $result = self::multiply($result, $base);
            }
            $exponent = intdiv($exponent, 2);
            if ($exponent !== 0) {
                $base = self::multiply($base, $base);
            }
        }
        return $result;
    }

    public static function saturatingAdd(int $a, int $b): int
    {
        return self::saturate($a + $b);
    }

    public static function saturatingSubtract(int $a, int $b): int
    {
        return self::saturate($a - $b);
    }

    public static function saturatingMultiply(int $a, int $b): int
    {
        return self::saturate($a * $b);
    }

    /**
     * Truncates quotient towards zero. Only PHP_INT_MIN / -1 can overflow.
     * @return ($mode is NativeResultMode::PreferInteger ? int|float : int)
     * @throws NumberDivisionByZeroException|NumberOverflowException
     */
    public static function divide(int $a, int $b, ?NativeResultMode $mode = null): int|float
    {
        if ($b === 0) {
            throw new NumberDivisionByZeroException('Division by zero.');
        }
        if ($a === PHP_INT_MIN && $b === -1) {
            return $mode !== NativeResultMode::PreferInteger
                ? throw new NumberOverflowException('Integer quotient exceeds native range.')
                : -(float) PHP_INT_MIN;
        }
        return intdiv($a, $b);
    }

    /** @throws NumberDivisionByZeroException|NumberOverflowException */
    public static function floorDiv(int $a, int $b): int
    {
        $q = self::divide($a, $b);
        return $a % $b !== 0 && (($a < 0) !== ($b < 0)) ? $q - 1 : $q;
    }

    /** @throws NumberDivisionByZeroException|NumberOverflowException */
    public static function ceilDiv(int $a, int $b): int
    {
        $q = self::divide($a, $b);
        return $a % $b !== 0 && (($a < 0) === ($b < 0)) ? $q + 1 : $q;
    }

    /** Remainder has the dividend's sign. @throws NumberDivisionByZeroException */
    public static function remainder(int $a, int $b): int
    {
        if ($b === 0) {
            throw new NumberDivisionByZeroException('Division by zero.');
        }
        return $a % $b;
    }

    /** Euclidean residue in [0, |b|). @throws NumberDivisionByZeroException */
    public static function modulo(int $a, int $b): int
    {
        $r = self::remainder($a, $b);
        return $r >= 0 ? $r : ($b < 0 ? $r - $b : $r + $b);
    }

    /** @throws NumberOverflowException */
    public static function gcd(int $a, int $b): int
    {
        // Negative magnitudes can represent PHP_INT_MIN without overflow.
        $a = $a > 0 ? -$a : $a;
        $b = $b > 0 ? -$b : $b;
        while ($b !== 0) {
            [$a, $b] = [$b, $a % $b];
        }
        return self::negate($a);
    }

    /** @throws NumberOverflowException */
    public static function lcm(int $a, int $b): int
    {
        if ($a === 0 || $b === 0) {
            return 0;
        }
        return self::abs(self::multiply(self::divide($a, self::gcd($a, $b)), $b));
    }

    /** @throws NumberDomainException|NumberOverflowException */
    public static function factorial(int $n): int
    {
        if ($n < 0) {
            throw new NumberDomainException('Factorial requires a non-negative integer.');
        }
        $result = 1;
        for ($i = 2; $i <= $n; ++$i) {
            $result = self::multiply($result, $i);
        }
        return $result;
    }

    /** @throws NumberDomainException|NumberOverflowException */
    public static function fibonacci(int $n): int
    {
        if ($n < 0) {
            throw new NumberDomainException('Index must be non-negative.');
        }
        if ($n === 0) {
            return 0;
        }
        $a = 0;
        $b = 1;
        for ($i = 1; $i < $n; ++$i) {
            [$a, $b] = [$b, self::add($a, $b)];
        }
        return $b;
    }

    /**
     * Round the original integer exactly to a decimal power.
     * @return ($resultMode is NativeResultMode::PreferInteger ? int|float : int)
     * @throws NumberOverflowException
     */
    public static function round(int $value, int $precision = 0, \RoundingMode $mode = \RoundingMode::HalfAwayFromZero, ?NativeResultMode $resultMode = null): int|float
    {
        if ($value === 0 || $precision >= 0) {
            return $value;
        }

        $quotient = DecimalRounding::integerCoefficient($value, $precision, $mode);
        if ($quotient === '0') {
            return 0;
        }
        if ($precision > -strlen((string) PHP_INT_MAX)) {
            $integer = NumberParser::tryParseInt($quotient . str_repeat('0', -$precision));
            if ($integer !== null) {
                return $integer;
            }
        }
        if ($resultMode !== NativeResultMode::PreferInteger || $precision < -308) {
            throw new NumberOverflowException('Rounded integer exceeds the native range.');
        }
        return FloatMath::finiteResult((float) ($quotient . 'e' . (-$precision)));
    }

    /**
     * @internal PHP's native integer operators may return float on overflow.
     * Return only an actual integer result; never reinterpret an overflowing
     * rounded float as an exact integer, even if its value fits the range.
     */
    public static function tryNativeResult(int|float $result): ?int
    {
        return is_int($result) ? $result : null;
    }

    /**
     * Resolve only an overflowing integer operator. The original operands
     * must be retained for exact rounding, not the native float probe.
     * @param 'add'|'subtract'|'multiply' $operation
     * @throws NumberOverflowException
     */
    private static function finishOverflow(int $a, int $b, ?NativeResultMode $mode, string $operation): float
    {
        if ($mode !== NativeResultMode::PreferInteger) {
            throw new NumberOverflowException('Integer result exceeds native range.');
        }

        // Recompute from the original operands only when promotion is required.
        return match ($operation) {
            'add' => Binary64Arithmetic::addNative($a, $b),
            'subtract' => Binary64Arithmetic::subtractNative($a, $b),
            'multiply' => Binary64Arithmetic::multiplyNative($a, $b),
        };
    }

    private static function saturate(int|float $result): int
    {
        return is_int($result) ? $result : ($result < 0 ? PHP_INT_MIN : PHP_INT_MAX);
    }

    private static function checked(int|float $result): int
    {
        if (!is_int($result)) {
            throw new NumberOverflowException('Integer result exceeds native range.');
        }
        return $result;
    }
}
