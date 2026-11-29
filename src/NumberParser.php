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
     * @throws NumberExceptionInterface
     */
    public static function parse(mixed $value): int|float
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_float($value)) {
            return self::parseFloat($value);
        }
        if (!is_string($value) || !NumericValueComparator::isValid($value)) {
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
     * @throws NumberExceptionInterface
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
        if (!is_string($value) || !NumericComparator::isIntegral($value)) {
            throw new InvalidNumberException('Expected an integral decimal value.');
        }
        $normalized = NumericValueComparator::normalize($value);
        if ($normalized === null) {
            throw new InvalidNumberException('Expected an integral decimal value.');
        }
        [$sign, $digits, , [$scaleSign, $scaleMagnitude]] = $normalized;
        if ($sign === 0) {
            return 0;
        }
        if (NumericComparator::compare($value, PHP_INT_MIN) < 0
            || NumericComparator::compare($value, PHP_INT_MAX) > 0) {
            throw new NumberOverflowException('Value exceeds the native integer range.');
        }
        // Integrality and range imply the scale fits int and any appended zeros are bounded.
        $scale = (int) $scaleMagnitude;
        if ($scaleSign < 0) {
            $digits = substr($digits, 0, strlen($digits) - $scale);
        } elseif ($scaleSign > 0) {
            $digits .= str_repeat('0', $scale);
        }
        return (int) (($sign < 0 ? '-' : '') . $digits);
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
     * @throws NumberExceptionInterface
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
