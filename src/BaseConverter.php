<?php

declare(strict_types=1);

namespace Componenta\Number;

use Componenta\Number\Exception\InvalidNumberException;
use Componenta\Number\Exception\NumberOverflowException;

/** Signed native integer conversion with explicit radix (2–36), no prefix interpretation. */
final class BaseConverter
{
    private const string DIGITS = '0123456789abcdefghijklmnopqrstuvwxyz';

    private function __construct() {}

    /** @throws InvalidNumberException|NumberOverflowException */
    public static function parse(string $value, int $radix): int
    {
        self::validateRadix($radix);
        if ($value === '') {
            throw new InvalidNumberException('Expected digits.');
        }
        $negative = $value[0] === '-';
        $start = $negative || $value[0] === '+' ? 1 : 0;
        $length = strlen($value);
        if ($start === $length) {
            throw new InvalidNumberException('Expected digits.');
        }
        $value = strtolower($value);
        // Validate the complete lexical form before arithmetic.
        if (strspn($value, substr(self::DIGITS, 0, $radix), $start) !== $length - $start) {
            throw new InvalidNumberException('Digit outside radix.');
        }
        $result = 0;
        for ($i = $start; $i < $length; ++$i) {
            $digit = strpos(self::DIGITS, $value[$i]);
            if ($digit === false) {
                throw new InvalidNumberException('Digit outside radix.');
            }
            $result = IntegerMath::checkedSubtract(IntegerMath::checkedMultiply($result, $radix), $digit);
        }
        return $negative ? $result : IntegerMath::negate($result);
    }

    /** @throws InvalidNumberException */
    public static function format(int $value, int $radix): string
    {
        self::validateRadix($radix);
        if ($value === 0) {
            return '0';
        }
        $negative = $value < 0;
        $value = $negative ? $value : -$value;
        $result = '';
        while ($value !== 0) {
            $result .= self::DIGITS[-($value % $radix)];
            $value = intdiv($value, $radix);
        }
        return ($negative ? '-' : '') . strrev($result);
    }

    /** @throws InvalidNumberException|NumberOverflowException */
    public static function convert(string $value, int $fromRadix, int $toRadix): string
    {
        self::validateRadix($toRadix);
        return self::format(self::parse($value, $fromRadix), $toRadix);
    }

    private static function validateRadix(int $radix): void
    {
        if ($radix < 2 || $radix > 36) {
            throw new InvalidNumberException('Radix must be between 2 and 36.');
        }
    }
}
