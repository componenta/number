<?php

declare(strict_types=1);

namespace Componenta\Number;

use Componenta\Number\Exception\InvalidNumberException;
use Componenta\Number\Exception\NumberOverflowException;
use Componenta\Number\Exception\NumberExceptionInterface;
use Componenta\Number\Internal\NumericValueComparator;

/** Decimal parser; never interprets a leading zero as octal. */
final class NumberParser
{
    private function __construct() {}

    /** Integer lexical forms remain integers; decimal/exponent forms are approximate floats.
     * @throws InvalidNumberException|NumberOverflowException
     */
    public static function parse(mixed $value): int|float
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_float($value)) {
            return self::parseFloat($value);
        }
        if (!is_string($value)) {
            throw new InvalidNumberException('Expected a decimal number.');
        }
        return strpbrk($value, '.eE') === false ? self::parseInt($value) : self::parseFloat($value);
    }

    public static function tryParse(mixed $value): int|float|null
    {
        try {
            return self::parse($value);
        } catch (NumberExceptionInterface) {
            return null;
        }
    }

    /** Exact conversion of integral decimal values or represented integral floats.
     * @throws InvalidNumberException|NumberOverflowException
     */
    public static function parseInt(mixed $value): int
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_float($value)) {
            if (!is_finite($value) || floor($value) !== $value) {
                throw new InvalidNumberException('Expected a finite integral value.');
            }
            if ($value < PHP_INT_MIN || $value >= -(float) PHP_INT_MIN) {
                throw new NumberOverflowException('Value exceeds the native integer range.');
            }
            return (int) $value;
        }
        if (!is_string($value)) {
            throw new InvalidNumberException('Expected an integral decimal value.');
        }

        // Fast path for integer lexemes; strip only PHP numeric whitespace.
        $lexeme = trim($value, " \t\n\r\v\f");
        if ($lexeme !== '') {
            $offset = ($lexeme[0] === '+' || $lexeme[0] === '-') ? 1 : 0;
            $length = strlen($lexeme);
            if ($length > $offset && strspn($lexeme, '0123456789', $offset) === $length - $offset) {
                return self::fromMagnitude(substr($lexeme, $offset), $lexeme[0] === '-');
            }
        }

        $normalized = NumericValueComparator::normalize($value);
        if ($normalized === null) {
            throw new InvalidNumberException('Expected an integral decimal value.');
        }
        [$sign, $digits, , [$scaleSign, $scaleMagnitude]] = $normalized;
        if ($sign === 0) {
            return 0;
        }

        if ($scaleSign < 0) {
            $length = strlen($digits);
            if (self::compareMagnitude($scaleMagnitude, (string) $length) >= 0) {
                throw new InvalidNumberException('Expected an integral decimal value.');
            }
            $scale = (int) $scaleMagnitude;
            if (strspn($digits, '0', $length - $scale, $scale) !== $scale) {
                throw new InvalidNumberException('Expected an integral decimal value.');
            }
            $digits = substr($digits, 0, $length - $scale);
        } elseif ($scaleSign > 0) {
            // Never expand an unbounded exponent.
            $remaining = strlen((string) PHP_INT_MAX) - strlen($digits);
            if ($remaining < 0 || self::compareMagnitude($scaleMagnitude, (string) $remaining) > 0) {
                throw new NumberOverflowException('Value exceeds the native integer range.');
            }
            $digits .= str_repeat('0', (int) $scaleMagnitude);
        }
        return self::fromMagnitude($digits, $sign < 0);
    }

    /** Convert decimal magnitude after lexical/integrality validation. */
    private static function fromMagnitude(string $digits, bool $negative): int
    {
        $digits = ltrim($digits, '0');
        if ($digits === '') {
            return 0;
        }
        $limit = $negative ? substr((string) PHP_INT_MIN, 1) : (string) PHP_INT_MAX;
        if (self::compareMagnitude($digits, $limit) > 0) {
            throw new NumberOverflowException('Value exceeds the native integer range.');
        }
        return (int) (($negative ? '-' : '') . $digits);
    }

    private static function compareMagnitude(string $a, string $b): int
    {
        return (strlen($a) <=> strlen($b)) ?: (strcmp($a, $b) <=> 0);
    }

    public static function tryParseInt(mixed $value): ?int
    {
        try {
            return self::parseInt($value);
        } catch (NumberExceptionInterface) {
            return null;
        }
    }

    /** Explicit approximate conversion to binary64; rejects overflow and nonzero underflow to zero.
     * @throws InvalidNumberException|NumberOverflowException
     */
    public static function parseFloat(mixed $value): float
    {
        if (!NumericComparator::isNumeric($value)) {
            throw new InvalidNumberException('Expected a finite decimal number.');
        }
        $result = (float) $value;
        if (!is_finite($result)) {
            throw new NumberOverflowException('Value exceeds the finite float range.');
        }
        if ($result == 0.0 && is_string($value) && NumericComparator::compare($value, 0) !== 0) {
            throw new NumberOverflowException('Nonzero decimal underflows to zero.');
        }
        return $result;
    }

    public static function tryParseFloat(mixed $value): ?float
    {
        try {
            return self::parseFloat($value);
        } catch (NumberExceptionInterface) {
            return null;
        }
    }
}
