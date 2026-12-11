<?php

declare(strict_types=1);

namespace Componenta\Number\Internal;

/**
 * Exact arithmetic on canonical unsigned decimal integer coefficients.
 * Operands contain ASCII digits and have no leading zeros except "0".
 * Exponent handling, signs and user-input limits belong to their callers.
 *
 * @internal
 */
final class UnsignedDecimal
{
    // Base and decimal width, followed by the largest factor blocks [exponent, divisor].
    // Each block satisfies divisor * base <= PHP_INT_MAX.
    private const array LIMB_FORMAT = PHP_INT_SIZE >= 8
        ? [1_000_000_000, 9, [2 => [33, 2 ** 33], 5 => [14, 5 ** 14]]]
        : [10_000, 4, [2 => [17, 2 ** 17], 5 => [7, 5 ** 7]]];

    private function __construct() {}

    /**
     * Extract min(v_factor(value), limit) factors; null extracts all.
     * Zero is preserved with count zero. Factors are restricted to 2 and 5.
     * @param 2|5 $factor
     * @param int<0, max>|null $limit
     * @return array{int<0, max>, string}
     */
    public static function factorOut(string $value, int $factor, ?int $limit = null): array
    {
        if ($limit === 0 || $value === '0' || ((int) $value[-1]) % $factor !== 0) {
            return [0, $value];
        }

        $count = 0;
        if (strlen($value) < strlen((string) PHP_INT_MAX)) {
            $number = (int) $value;
            while (($limit === null || $count < $limit) && $number % $factor === 0) {
                $number = intdiv($number, $factor);
                ++$count;
            }

            return [$count, (string) $number];
        }

        // Work on base-10 limbs instead of re-reading every decimal digit
        // and allocating a quotient string for each block division.
        [$base, $digitsPerLimb, $factorBlocks] = self::LIMB_FORMAT;
        $limbs = self::decimalToLimbs($value, $digitsPerLimb);
        [$blockPower, $blockDivisor] = $factorBlocks[$factor];

        while (($limit === null || $count + $blockPower <= $limit)
            && $limbs[count($limbs) - 1] % $factor === 0
        ) {
            [$quotient, $remainder] = self::divideFactorLimbs($limbs, $blockDivisor, $base);
            if ($remainder !== 0) {
                break;
            }

            $limbs = $quotient;
            $count += $blockPower;
        }

        // Both possible factors divide the limb base. The last limb
        // alone therefore determines whether a single-factor division
        // has an exact quotient.
        while (($limit === null || $count < $limit)
            && $limbs[count($limbs) - 1] % $factor === 0
        ) {
            [$limbs] = self::divideFactorLimbs($limbs, $factor, $base);
            ++$count;
        }

        return [$count, self::limbsToDecimal($limbs, $digitsPerLimb)];
    }

    /** Exact integer divisibility. The denominator must be positive. */
    public static function isDivisible(string $numerator, string $denominator): bool
    {
        if ($numerator === '0' || $denominator === '1') {
            return true;
        }

        $order = self::compare($numerator, $denominator);
        if ($order <= 0) {
            return $order === 0;
        }
        if (strlen($numerator) < strlen((string) PHP_INT_MAX)) {
            return (int) $numerator % (int) $denominator === 0;
        }

        [$base, $digitsPerLimb] = self::LIMB_FORMAT;
        $dividend = self::decimalToLimbs($numerator, $digitsPerLimb);
        $divisor = self::decimalToLimbs($denominator, $digitsPerLimb);
        $divisorLength = count($divisor);

        if ($divisorLength === 1) {
            $remainder = 0;

            foreach ($dividend as $limb) {
                $remainder = (($remainder * $base) + $limb) % $divisor[0];
            }

            return $remainder === 0;
        }

        $normalizer = intdiv($base, $divisor[0] + 1);

        if ($normalizer > 1) {
            $dividend = self::multiplyLimbsBySmall($dividend, $normalizer, $base);
            $divisor = self::multiplyLimbsBySmall($divisor, $normalizer, $base);
        }

        array_unshift($dividend, 0);
        $divisorLength = count($divisor);
        $quotientLength = count($dividend) - $divisorLength;

        for ($offset = 0; $offset < $quotientLength; $offset++) {
            $leading = ($dividend[$offset] * $base) + $dividend[$offset + 1];
            $quotient = intdiv($leading, $divisor[0]);
            $remainder = $leading % $divisor[0];

            if ($quotient >= $base) {
                $quotient = $base - 1;
                $remainder = $leading - ($quotient * $divisor[0]);
            }

            while ($quotient * $divisor[1]
                > ($remainder * $base) + $dividend[$offset + 2]
            ) {
                $quotient--;
                $remainder += $divisor[0];

                if ($remainder >= $base) {
                    break;
                }
            }

            if ($quotient === 0) {
                continue;
            }

            self::subtractQuotientDigit($dividend, $offset, $divisor, $quotient, $base);
        }

        for ($i = count($dividend) - $divisorLength; $i < count($dividend); $i++) {
            if ($dividend[$i] !== 0) {
                return false;
            }
        }

        return true;
    }

    /** @return -1|0|1 */
    public static function compare(string $left, string $right): int
    {
        $lengthComparison = strlen($left) <=> strlen($right);

        if ($lengthComparison !== 0) {
            return $lengthComparison;
        }

        return strcmp($left, $right) <=> 0;
    }

    public static function add(string $left, string $right): string
    {
        $leftIndex = strlen($left) - 1;
        $rightIndex = strlen($right) - 1;
        $carry = 0;
        $result = '';

        while ($leftIndex >= 0 || $rightIndex >= 0 || $carry !== 0) {
            $leftDigit = $leftIndex >= 0 ? ord($left[$leftIndex]) - 48 : 0;
            $rightDigit = $rightIndex >= 0 ? ord($right[$rightIndex]) - 48 : 0;
            $sum = $leftDigit + $rightDigit + $carry;
            $result .= (string) ($sum % 10);
            $carry = intdiv($sum, 10);
            $leftIndex--;
            $rightIndex--;
        }

        return strrev($result);
    }

    /**
     * Subtracts two unsigned decimal integers. $left must be >= $right.
     */
    public static function subtract(string $left, string $right): string
    {
        $leftIndex = strlen($left) - 1;
        $rightIndex = strlen($right) - 1;
        $borrow = 0;
        $result = '';

        while ($leftIndex >= 0) {
            $leftDigit = ord($left[$leftIndex]) - 48 - $borrow;
            $rightDigit = $rightIndex >= 0 ? ord($right[$rightIndex]) - 48 : 0;

            if ($leftDigit < $rightDigit) {
                $leftDigit += 10;
                $borrow = 1;
            } else {
                $borrow = 0;
            }

            $result .= (string) ($leftDigit - $rightDigit);
            $leftIndex--;
            $rightIndex--;
        }

        $result = ltrim(strrev($result), '0');

        return $result === '' ? '0' : $result;
    }

    /**
     * Exact product of canonical unsigned decimal coefficients.
     * Each multiply-accumulate intermediate is bounded by base^2 - 1,
     * which fits the selected native width independently of input length.
     */
    public static function multiply(string $left, string $right): string
    {
        // The product has at most the sum of the coefficient lengths.
        // 18 decimal digits on 64-bit, or 9 on 32-bit, always fit int.
        // This is a conservative proof, not a floating overflow probe.
        if (strlen($left) + strlen($right) <= (PHP_INT_SIZE === 8 ? 18 : 9)) {
            return (string) ((int) $left * (int) $right);
        }

        [$base, $digitsPerLimb] = self::LIMB_FORMAT;
        $a = self::decimalToLimbs($left, $digitsPerLimb);
        $b = self::decimalToLimbs($right, $digitsPerLimb);
        $result = array_fill(0, count($a) + count($b), 0);

        for ($i = count($a) - 1; $i >= 0; --$i) {
            $carry = 0;
            for ($j = count($b) - 1; $j >= 0; --$j) {
                $index = $i + $j + 1;
                $word = $a[$i] * $b[$j] + $result[$index] + $carry;
                $result[$index] = $word % $base;
                $carry = intdiv($word, $base);
            }
            $result[$i] = $carry;
        }

        /** @var list<int> $result */
        return self::limbsToDecimal($result, $digitsPerLimb);
    }

    /** @param list<int> $limbs */
    private static function limbsToDecimal(array $limbs, int $digitsPerLimb): string
    {
        $coefficient = (string) $limbs[0];
        for ($i = 1, $length = count($limbs); $i < $length; ++$i) {
            $coefficient .= str_pad((string) $limbs[$i], $digitsPerLimb, '0', STR_PAD_LEFT);
        }
        $coefficient = ltrim($coefficient, '0');

        return $coefficient === '' ? '0' : $coefficient;
    }

    /**
     * @param list<int> $limbs
     * @return array{list<int>, int}
     */
    private static function divideFactorLimbs(array $limbs, int $divisor, int $base): array
    {
        $remainder = 0;
        $quotient = [];

        foreach ($limbs as $limb) {
            // divisor*base <= PHP_INT_MAX; all intermediates are exact
            // on both supported native integer widths.
            $number = $remainder * $base + $limb;
            $digit = intdiv($number, $divisor);
            $remainder = $number % $divisor;
            if ($quotient !== [] || $digit !== 0) {
                $quotient[] = $digit;
            }
        }

        // A positive input has a nonempty quotient on exact division.
        // On an inexact block the caller only needs the remainder.
        return [$quotient, $remainder];
    }

    /** @return list<int> */
    private static function decimalToLimbs(string $value, int $digitsPerLimb): array
    {
        $firstLength = strlen($value) % $digitsPerLimb;
        $offset = 0;
        $limbs = [];

        if ($firstLength !== 0) {
            $limbs[] = (int) substr($value, 0, $firstLength);
            $offset = $firstLength;
        }

        for ($length = strlen($value); $offset < $length; $offset += $digitsPerLimb) {
            $limbs[] = (int) substr($value, $offset, $digitsPerLimb);
        }

        return $limbs;
    }

    /**
     * @param list<int> $limbs
     * @return list<int>
     */
    private static function multiplyLimbsBySmall(array $limbs, int $multiplier, int $base): array
    {
        $carry = 0;

        for ($i = count($limbs) - 1; $i >= 0; $i--) {
            $product = ($limbs[$i] * $multiplier) + $carry;
            $limbs[$i] = $product % $base;
            $carry = intdiv($product, $base);
        }

        if ($carry !== 0) {
            array_unshift($limbs, $carry);
        }

        // Assignments above only replace existing contiguous offsets.
        /** @var list<int> $limbs */
        return $limbs;
    }

    /**
     * Subtract the estimated quotient digit in place. Normalization and
     * the leading two divisor limbs ensure that the estimate is exact
     * or at most one too large. A borrow out of the segment therefore
     * requires adding the divisor back exactly once (Algorithm D).
     *
     * @param array<int, int> $dividend Contiguous at the updated segment.
     * @param list<int> $divisor
     */
    private static function subtractQuotientDigit(array &$dividend, int $offset, array $divisor, int $quotient, int $base): void
    {
        $carry = 0;
        $length = count($divisor);
        for ($i = $length - 1; $i >= 0; --$i) {
            $index = $offset + $i + 1;
            $product = $quotient * $divisor[$i] + $carry;
            $carry = intdiv($product, $base);
            $difference = $dividend[$index] - ($product % $base);
            if ($difference < 0) {
                $difference += $base;
                ++$carry;
            }
            $dividend[$index] = $difference;
        }
        $leading = $dividend[$offset] - $carry;
        if ($leading < 0) {
            $carry = 0;
            for ($i = $length - 1; $i >= 0; --$i) {
                $index = $offset + $i + 1;
                $sum = $dividend[$index] + $divisor[$i] + $carry;
                $carry = (int) ($sum >= $base);
                $dividend[$index] = $sum - $carry * $base;
            }
            $leading += $carry;
        }
        $dividend[$offset] = $leading;
    }
}
