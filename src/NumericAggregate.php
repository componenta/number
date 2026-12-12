<?php

declare(strict_types=1);

namespace Componenta\Number;

use Componenta\Number\Exception\InvalidNumberException;
use Componenta\Number\Exception\NumberDomainException;
use Componenta\Number\Exception\NumberOverflowException;
use Componenta\Number\Exception\NumberResourceLimitException;
use Componenta\Number\Internal\DyadicArithmetic;
use Componenta\Number\Internal\UnsignedBinary;

/**
 * Single-pass aggregation over finite native numeric values.
 * Integer results are checked; mixed and floating results round once
 * from the exact represented operands to nearest-even binary64.
 *
 * @phpstan-import-type Dyadic from DyadicArithmetic
 */
final class NumericAggregate
{
    /** Maximum odd significand width retained by product(), by default. */
    public const int DEFAULT_MAX_PRODUCT_BITS = 65536;

    // A split exponent avoids intermediate native integer overflow even
    // when a long run of factors is cancelled by a later inverse scale.
    private const int EXPONENT_BASE = 65536;

    private function __construct() {}

    /**
     * Empty input returns integer zero. Any float selects a float result.
     * Only the final mathematical result is checked for overflow.
     *
     * @param iterable<mixed, mixed> $values
     * @throws InvalidNumberException|NumberOverflowException
     */
    public static function sum(iterable $values, ?NativeResultMode $mode = null): int|float
    {
        [$total, $floating] = self::accumulate($values, false, $mode);

        // A checked native sum already has the required integer representation.
        // Keep the existing exact rounding path for floating results.
        if (is_int($total)) {
            if (!$floating) {
                return $total;
            }
            $total = DyadicArithmetic::decompose($total);
        }
        return self::finish($total, $floating, $mode);
    }

    /**
     * Compute the exact sum divided by the exact item count before rounding.
     * An intermediate sum may exceed both the integer and binary64 ranges.
     *
     * @param iterable<mixed, mixed> $values
     * @return ($mode is NativeResultMode::PreferInteger ? int|float : float)
     * @throws InvalidNumberException|NumberDomainException|NumberResourceLimitException
     */
    public static function average(iterable $values, ?NativeResultMode $mode = null): int|float
    {
        [$total, $floating, $count] = self::accumulate($values, true, $mode);

        if ($count === 0) {
            throw new NumberDomainException('Average requires at least one value.');
        }

        $denominator = DyadicArithmetic::decompose($count);
        if ($mode === NativeResultMode::PreferInteger && !$floating) {
            // A native total divided by a positive item count cannot
            // overflow. Test exact divisibility before any float conversion.
            $integer = is_int($total)
                ? ($total % $count === 0 ? intdiv($total, $count) : null)
                : DyadicArithmetic::tryIntegerQuotient($total, $denominator);
            if ($integer !== null) {
                return $integer;
            }
        }
        return DyadicArithmetic::quotient(
            is_int($total) ? DyadicArithmetic::decompose($total) : $total,
            $denominator,
        );
    }

    /**
     * Empty input returns integer one. Any float selects a float result.
     * The exact odd coefficient is bounded by maxCoefficientBits (at least
     * the native integer width). All values are checked, including after
     * zero or exhaustion of the coefficient budget. A zero factor makes
     * the exact product zero; float zero preserves the product's sign.
     *
     * @param iterable<mixed, mixed> $values
     * @throws InvalidNumberException|NumberDomainException|NumberOverflowException|NumberResourceLimitException
     */
    public static function product(iterable $values, int $maxCoefficientBits = self::DEFAULT_MAX_PRODUCT_BITS): int|float
    {
        if ($maxCoefficientBits < PHP_INT_SIZE * 8) {
            throw new NumberDomainException('Product coefficient budget must be at least the native integer width.');
        }

        $bits = '1';
        $pending = 1;
        $high = $low = $count = 0;
        $negative = $floating = $zero = $exhausted = false;

        foreach ($values as $value) {
            $number = self::requireNumber($value);
            if ($count === PHP_INT_MAX) {
                throw new NumberResourceLimitException('Product item count exceeds the native integer range.');
            }
            ++$count;
            $floating = $floating || is_float($number);
            if ($number < 0 || (is_float($number) && $number === 0.0 && fdiv(1.0, $number) < 0.0)) {
                $negative = !$negative;
            }

            if ($number == 0) {
                $zero = true;
                continue;
            }

            if ($zero || $exhausted) {
                continue;
            }

            [, $factor, $scale] = DyadicArithmetic::decompose($number);
            // Batch exact native factors to avoid repeatedly converting the
            // growing binary coefficient to and from limbs. Never promote
            // a native multiplication to float. A wide binary64 factor on
            // 32-bit PHP must still be multiplied using binary strings.
            if ($factor !== '1') {
                if (strlen($factor) < PHP_INT_SIZE * 8) {
                    $word = (int) bindec($factor);
                    if ($pending <= intdiv(PHP_INT_MAX, $word)) {
                        $pending *= $word;
                    } else {
                        $bits = UnsignedBinary::multiply($bits, decbin($pending));
                        $pending = $word;
                    }
                } else {
                    if ($pending !== 1) {
                        $bits = UnsignedBinary::multiply($bits, decbin($pending));
                        $pending = 1;
                    }
                    if (strlen($bits) <= $maxCoefficientBits) {
                        $bits = UnsignedBinary::multiply($bits, $factor);
                    }
                }
                // The odd coefficient cannot shrink before a zero factor.
                // At most one native batch is retained beyond the budget.
                if (strlen($bits) > $maxCoefficientBits) {
                    $exhausted = true;
                    $bits = '1';
                    $pending = 1;
                    continue;
                }
            }

            // The count limit bounds |high| below PHP_INT_MAX because each
            // finite native operand contributes less than EXPONENT_BASE bits.
            $low += $scale;
            if ($low >= self::EXPONENT_BASE) {
                $low -= self::EXPONENT_BASE;
                ++$high;
            } elseif ($low < 0) {
                $low += self::EXPONENT_BASE;
                --$high;
            }
        }

        $sign = $negative ? -1 : 1;
        if ($zero) {
            // Apply the sign at runtime because OPcache can pool opposite zero literals.
            return $floating ? $sign * 0.0 : 0;
        }

        if (!$exhausted && $pending !== 1) {
            $bits = UnsignedBinary::multiply($bits, decbin($pending));
            $exhausted = strlen($bits) > $maxCoefficientBits;
        }

        if ($exhausted) {
            if (!$floating) {
                // Nonzero integer magnitudes never decrease.
                throw new NumberOverflowException('Integer product exceeds the native range.');
            }
            throw new NumberResourceLimitException('Exact product exceeds its coefficient budget.');
        }

        // Combine the exponent and bit length without expanding the
        // coefficient into an enormous string of trailing zero bits.
        $length = strlen($bits) - 1;
        $position = $low + $length % self::EXPONENT_BASE;
        $offset = intdiv($length, self::EXPONENT_BASE) + intdiv($position, self::EXPONENT_BASE);
        if ($high > 0) {
            throw new NumberOverflowException('Product exceeds the native range.');
        }
        $topHigh = $high + $offset;
        if ($topHigh > 0) {
            throw new NumberOverflowException('Product exceeds the native range.');
        }
        if ($topHigh < -1) {
            return $sign * 0.0;
        }
        $top = $topHigh * self::EXPONENT_BASE + $position % self::EXPONENT_BASE;
        if ($top > 1023) {
            throw new NumberOverflowException('Product exceeds the native range.');
        }
        if ($top < -1075) {
            return $sign * 0.0;
        }

        return self::finish([$sign, $bits, $top - $length], $floating);
    }

    /**
     * Exact native ordering; return the first minimum with its original type.
     *
     * @param iterable<mixed, mixed> $values
     * @throws InvalidNumberException|NumberDomainException
     */
    public static function min(iterable $values): int|float
    {
        return self::extremum($values, -1);
    }

    /**
     * Exact native ordering; return the first maximum with its original type.
     *
     * @param iterable<mixed, mixed> $values
     * @throws InvalidNumberException|NumberDomainException
     */
    public static function max(iterable $values): int|float
    {
        return self::extremum($values, 1);
    }

    /**
     * Keep native integer arithmetic on its fast path while possible;
     * promote to an exact dyadic accumulator rather than a rounded float.
     * Zero terms need no alignment. A nonzero sum of finite binary64
     * operands has at most the binary64 exponent span plus log2(n) bits.
     *
     * @param iterable<mixed, mixed> $values
     * @return array{int|Dyadic, bool, int<0, max>}
     * @throws InvalidNumberException|NumberResourceLimitException
     */
    private static function accumulate(iterable $values, bool $countValues, ?NativeResultMode $mode): array
    {
        $native = 0;
        $exact = null;
        $floating = false;
        $count = 0;

        foreach ($values as $value) {
            $number = self::requireNumber($value);
            if ($mode === NativeResultMode::PreferInteger && is_float($number)) {
                $number = NumberParser::tryParseInt($number) ?? $number;
            }
            if ($countValues) {
                if ($count === PHP_INT_MAX) {
                    throw new NumberResourceLimitException('Average item count exceeds the native integer range.');
                }
                ++$count;
            }
            $floating = $floating || is_float($number);
            // The native minimum and exclusive positive bound are exactly
            // representable in binary64 on either integer width. Retain the
            // original operand and float flag for the exact fallback.
            if ($exact === null && (is_int($number) || ($number >= (float) PHP_INT_MIN
                && $number < -(float) PHP_INT_MIN && floor($number) === $number))) {
                try {
                    $native = IntegerMath::add($native, (int) $number);
                    continue;
                } catch (NumberOverflowException) {
                    // Preserve both original operands below.
                }
            }

            $exact ??= DyadicArithmetic::decompose($native);
            $term = DyadicArithmetic::decompose($number);
            if ($term[0] !== 0) {
                $exact = $exact[0] === 0 ? $term : DyadicArithmetic::sum([$exact, $term]);
                // Complete cancellation restores the native accumulator.
                // The previous native value is stale after promotion.
                if ($exact[0] === 0) {
                    $native = 0;
                    $exact = null;
                }
            }
        }

        return [$exact ?? $native, $floating, $count];
    }

    /**
     * @param Dyadic $value
     * @throws NumberOverflowException
     */
    private static function finish(array $value, bool $floating, ?NativeResultMode $mode = null): int|float
    {
        if ($floating) {
            return FloatMath::finiteResult(DyadicArithmetic::quotient($value, DyadicArithmetic::ONE));
        }

        // Integer zero is already returned by sum() or product().
        // The remaining integer-only exact value has a nonzero sign
        // and a nonnegative binary scale.
        [$sign, $bits, $scale] = $value;
        // Check the magnitude before bindec or allocating trailing zeros.
        $limit = DyadicArithmetic::decompose($sign < 0 ? PHP_INT_MIN : PHP_INT_MAX);
        $limit[0] = 1;
        $comparison = DyadicArithmetic::compareMagnitude([1, $bits, $scale], $limit);
        if ($comparison > 0) {
            if ($mode === NativeResultMode::PreferInteger) {
                return FloatMath::finiteResult(DyadicArithmetic::quotient($value, DyadicArithmetic::ONE));
            }
            throw new NumberOverflowException('Integer aggregate exceeds the native range.');
        }
        if ($sign < 0 && $comparison === 0) {
            return PHP_INT_MIN;
        }

        return $sign * (int) bindec($bits . str_repeat('0', $scale));
    }

    /**
     * @param iterable<mixed, mixed> $values
     * @param -1|1 $direction
     * @throws InvalidNumberException|NumberDomainException
     */
    private static function extremum(iterable $values, int $direction): int|float
    {
        $best = null;
        foreach ($values as $value) {
            $number = self::requireNumber($value);
            if ($best === null || NumericComparator::compareNative($number, $best) === $direction) {
                $best = $number;
            }
        }

        return $best ?? throw new NumberDomainException('Extremum requires at least one value.');
    }

    /** @throws InvalidNumberException */
    private static function requireNumber(mixed $value): int|float
    {
        if (!is_int($value) && (!is_float($value) || !is_finite($value))) {
            throw new InvalidNumberException('Aggregate expects finite int or float values, got ' . get_debug_type($value) . '.');
        }

        return $value;
    }
}
