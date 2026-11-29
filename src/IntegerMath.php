<?php

declare(strict_types=1);

namespace Componenta\Number;

use Componenta\Number\Exception\NumberOverflowException;
use Componenta\Number\Exception\NumberDomainException;
use Componenta\Number\Exception\NumberDivisionByZeroException;

/** Arithmetic on native signed integers. Never silently promotes results to float. */
final class IntegerMath
{
    private function __construct() {}

    /** @throws NumberOverflowException */
    public static function checkedAdd(int $a, int $b): int
    {
        return self::checked($a + $b);
    }

    /** @throws NumberOverflowException */
    public static function checkedSubtract(int $a, int $b): int
    {
        return self::checked($a - $b);
    }

    /** @throws NumberOverflowException */
    public static function checkedMultiply(int $a, int $b): int
    {
        return self::checked($a * $b);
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
                $result = self::checkedMultiply($result, $base);
            }
            $exponent = intdiv($exponent, 2);
            if ($exponent !== 0) {
                $base = self::checkedMultiply($base, $base);
            }
        }
        return $result;
    }

    public static function saturatingAdd(int $a, int $b): int
    {
        $result = $a + $b;
        return is_int($result) ? $result : ($b < 0 ? PHP_INT_MIN : PHP_INT_MAX);
    }

    public static function saturatingSubtract(int $a, int $b): int
    {
        $result = $a - $b;
        return is_int($result) ? $result : ($b > 0 ? PHP_INT_MIN : PHP_INT_MAX);
    }

    public static function saturatingMultiply(int $a, int $b): int
    {
        $result = $a * $b;
        return is_int($result) ? $result : ((($a < 0) !== ($b < 0)) ? PHP_INT_MIN : PHP_INT_MAX);
    }

    /** Truncates quotient towards zero. @throws NumberDivisionByZeroException|NumberOverflowException */
    public static function divide(int $a, int $b): int
    {
        if ($b === 0) {
            throw new NumberDivisionByZeroException('Division by zero.');
        }
        if ($a === PHP_INT_MIN && $b === -1) {
            throw new NumberOverflowException('Integer quotient exceeds native range.');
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
        return self::abs(self::checkedMultiply(self::divide($a, self::gcd($a, $b)), $b));
    }

    /** @throws NumberDomainException|NumberOverflowException */
    public static function factorial(int $n): int
    {
        if ($n < 0) {
            throw new NumberDomainException('Factorial requires a non-negative integer.');
        }
        $result = 1;
        for ($i = 2; $i <= $n; ++$i) {
            $result = self::checkedMultiply($result, $i);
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
            [$a, $b] = [$b, self::checkedAdd($a, $b)];
        }
        return $b;
    }

    /** Round exactly to a decimal power, preserving int or throwing on overflow.
     * @throws NumberOverflowException
     */
    public static function round(int $value, int $precision = 0, \RoundingMode $mode = \RoundingMode::HalfAwayFromZero): int
    {
        if ($value === 0 || $precision >= 0) {
            return $value;
        }

        $negative = $value < 0;
        $digits = ltrim((string) $value, '-');
        $length = strlen($digits);
        if ($precision < -$length) {
            // Also handles PHP_INT_MIN precision without negating it.
            $quotient = 0;
            $half = -1;
        } else {
            $places = -$precision;
            $split = $length - $places;
            $quotient = (int) substr($digits, 0, $split);
            $tail = substr($digits, $split);
            if (strspn($tail, '0') === $places) {
                return $value;
            }
            $half = $tail[0] <=> '5';
            if ($half === 0 && strspn($tail, '0', 1) !== $places - 1) {
                $half = 1;
            }
        }

        $increment = match ($mode) {
            \RoundingMode::TowardsZero => false,
            \RoundingMode::AwayFromZero => true,
            \RoundingMode::NegativeInfinity => $negative,
            \RoundingMode::PositiveInfinity => !$negative,
            \RoundingMode::HalfAwayFromZero => $half >= 0,
            \RoundingMode::HalfTowardsZero => $half > 0,
            \RoundingMode::HalfEven => $half > 0 || ($half === 0 && $quotient % 2 === 1),
            \RoundingMode::HalfOdd => $half > 0 || ($half === 0 && $quotient % 2 === 0),
        };
        if ($increment) {
            ++$quotient;
        }
        if ($quotient === 0) {
            return 0;
        }
        if ($precision <= -strlen((string) PHP_INT_MAX)) {
            throw new NumberOverflowException('Rounded integer exceeds the native range.');
        }
        return NumberParser::parseInt(($negative ? '-' : '') . $quotient . str_repeat('0', -$precision));
    }

    private static function checked(int|float $result): int
    {
        if (!is_int($result)) {
            throw new NumberOverflowException('Integer result exceeds native range.');
        }
        return $result;
    }
}
