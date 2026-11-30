<?php

declare(strict_types=1);

namespace Componenta\Number\Internal;

/**
 * Exact unsigned binary integers represented by canonical bit strings.
 * Zero is "0"; nonzero coefficients begin with one. Arithmetic is
 * independent of native integer width; callers bound operand sizes.
 *
 * @internal
 */
final class UnsignedBinary
{
    private function __construct() {}

    /** @return non-empty-string */
    public static function trim(string $bits): string
    {
        $bits = ltrim($bits, '0');
        return $bits === '' ? '0' : $bits;
    }

    /** @return -1|0|1 */
    public static function compare(string $a, string $b): int
    {
        return (strlen($a) <=> strlen($b)) ?: (strcmp($a, $b) <=> 0);
    }

    /** @return non-empty-string */
    public static function add(string $a, string $b): string
    {
        return self::combine($a, $b, 1);
    }

    /**
     * Subtract unsigned a >= b.
     * @return non-empty-string
     */
    public static function subtract(string $a, string $b): string
    {
        return self::combine($a, $b, -1);
    }

    /**
     * Combine unsigned coefficients in native-width chunks. Reserving
     * two bits keeps both the sum with carry and the difference with
     * borrow inside the signed native integer range. The arithmetic
     * right shift propagates a borrow as -1, or an addition carry as 1.
     *
     * @param -1|1 $sign
     * @return non-empty-string
     */
    private static function combine(string $a, string $b, int $sign): string
    {
        $width = PHP_INT_SIZE * 8 - 2;
        $i = strlen($a);
        $j = strlen($b);
        if ($i <= $width && $j <= $width) {
            /** @var non-empty-string $result */
            $result = decbin((int) bindec($a) + $sign * (int) bindec($b));
            return $result;
        }

        $mask = (1 << $width) - 1;
        $carry = 0;
        $chunks = [];
        while ($i > 0 || $j > 0) {
            $leftStart = max(0, $i - $width);
            $rightStart = max(0, $j - $width);
            $left = $i === 0 ? 0 : (int) bindec(substr($a, $leftStart, $i - $leftStart));
            $right = $j === 0 ? 0 : (int) bindec(substr($b, $rightStart, $j - $rightStart));
            $word = $left + $sign * $right + $carry;
            $chunks[] = str_pad(decbin($word & $mask), $width, '0', STR_PAD_LEFT);
            $carry = $word >> $width;
            $i = $leftStart;
            $j = $rightStart;
        }
        if ($carry > 0) {
            $chunks[] = '1';
        }

        return self::trim(implode('', array_reverse($chunks)));
    }

    /** Exact product of canonical unsigned binary integers.
     * @return non-empty-string
     */
    public static function multiply(string $a, string $b): string
    {
        // Use 15-bit limbs for bounded significands of any supported size;
        // multiply-accumulate intermediates also fit a signed 32-bit int.
        $left = self::limbs($a);
        $right = self::limbs($b);
        $result = array_fill(0, count($left) + count($right), 0);
        foreach ($left as $i => $x) {
            $carry = 0;
            foreach ($right as $j => $y) {
                $word = $result[$i + $j] + $x * $y + $carry;
                $result[$i + $j] = $word & 32767;
                $carry = $word >> 15;
            }
            $result[$i + count($right)] = $carry;
        }
        $bits = '';
        foreach (array_reverse($result) as $word) {
            $bits .= str_pad(decbin($word), 15, '0', STR_PAD_LEFT);
        }
        return self::trim($bits);
    }

    /**
     * Exact integer division with canonical quotient and remainder.
     * Both operands are unsigned; the divisor must be nonzero.
     * @param non-empty-string $numerator
     * @param non-empty-string $denominator
     * @return array{non-empty-string, non-empty-string}
     */
    public static function divide(string $numerator, string $denominator): array
    {
        if ($denominator === '0') {
            throw new \LogicException('Expected a positive binary divisor.');
        }
        if (strlen($numerator) < PHP_INT_SIZE * 8 && strlen($denominator) < PHP_INT_SIZE * 8) {
            $n = (int) bindec($numerator);
            $d = (int) bindec($denominator);
            // decbin always emits at least one digit, including for zero.
            /** @var non-empty-string $quotient */
            $quotient = decbin(intdiv($n, $d));
            /** @var non-empty-string $remainder */
            $remainder = decbin($n % $d);

            return [$quotient, $remainder];
        }
        $quotient = '';
        for ($shift = strlen($numerator) - strlen($denominator); $shift >= 0; --$shift) {
            $candidate = $denominator . str_repeat('0', $shift);
            if (self::compare($numerator, $candidate) >= 0) {
                $numerator = self::subtract($numerator, $candidate);
                $quotient .= '1';
            } else {
                $quotient .= '0';
            }
        }

        return [self::trim($quotient), $numerator];
    }

    /** @return list<int> */
    private static function limbs(string $bits): array
    {
        $result = [];
        for ($end = strlen($bits); $end > 0; $end -= 15) {
            $start = max(0, $end - 15);
            $result[] = (int) bindec(substr($bits, $start, $end - $start));
        }
        return $result;
    }
}
