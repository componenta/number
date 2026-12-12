<?php

declare(strict_types=1);

namespace Componenta\Number;

use Componenta\Number\Exception\InvalidNumberException;
use Componenta\Number\Exception\NumberOverflowException;
use Componenta\Number\Exception\NumberExceptionInterface;
use Componenta\Number\Internal\NumericValueComparator;
use Componenta\Number\Internal\UnsignedDecimal;

/** Decimal parser; never interprets a leading zero as octal. */
final class NumberParser
{
    // Binary64 rounding midpoints have fewer than 800 significant decimal
    // digits, including the zero/subnormal and finite/infinite boundaries.
    private const int ROUNDING_SIGNIFICANT_DIGITS = 800;
    private const int LONG_FLOAT_INPUT_LENGTH = 1024;
    private const int NATIVE_DECIMAL_DIGITS = PHP_INT_SIZE === 8 ? 18 : 9;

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
        return is_int($value) ? $value : self::readInteger($value, true);
    }

    /**
     * @return ($checked is true ? int : int|null)
     * @throws InvalidNumberException|NumberOverflowException
     */
    private static function readInteger(mixed $value, bool $checked): ?int
    {
        if (is_float($value)) {
            if (!is_finite($value) || floor($value) !== $value) {
                return $checked ? throw new InvalidNumberException('Expected a finite integral value.') : null;
            }
            if ($value < PHP_INT_MIN || $value >= -(float) PHP_INT_MIN) {
                return $checked ? throw new NumberOverflowException('Value exceeds the native integer range.') : null;
            }
            return (int) $value;
        }
        if (!is_string($value)) {
            return $checked ? throw new InvalidNumberException('Expected an integral decimal value.') : null;
        }

        // Fast path for integer lexemes; strip only PHP numeric whitespace.
        $lexeme = trim($value, " \t\n\r\v\f");
        if ($lexeme !== '') {
            $offset = ($lexeme[0] === '+' || $lexeme[0] === '-') ? 1 : 0;
            $length = strlen($lexeme);
            if ($length > $offset && strspn($lexeme, '0123456789', $offset) === $length - $offset) {
                return self::fromMagnitude(substr($lexeme, $offset), $lexeme[0] === '-', $checked);
            }
        }

        $normalized = NumericValueComparator::normalize($value);
        if ($normalized === null) {
            return $checked ? throw new InvalidNumberException('Expected an integral decimal value.') : null;
        }
        [$sign, $digits, , $scale] = $normalized;
        return self::integerFromParts($sign, $digits, $scale, $checked);
    }

    /**
     * @param -1|0|1 $sign
     * @param array{-1|0|1, string} $scale
     * @return ($checked is true ? int : int|null)
     * @throws InvalidNumberException|NumberOverflowException
     */
    private static function integerFromParts(int $sign, string $digits, array $scale, bool $checked): ?int
    {
        [$scaleSign, $scaleMagnitude] = $scale;
        if ($sign === 0) {
            return 0;
        }

        if ($scaleSign < 0) {
            $length = strlen($digits);
            if (UnsignedDecimal::compare($scaleMagnitude, (string) $length) >= 0) {
                return $checked ? throw new InvalidNumberException('Expected an integral decimal value.') : null;
            }
            $scale = (int) $scaleMagnitude;
            if (strspn($digits, '0', $length - $scale, $scale) !== $scale) {
                return $checked ? throw new InvalidNumberException('Expected an integral decimal value.') : null;
            }
            $digits = substr($digits, 0, $length - $scale);
        } elseif ($scaleSign > 0) {
            $nativeDigits = strlen((string) PHP_INT_MAX);
            if (strlen($digits) >= $nativeDigits) {
                return $checked ? throw new NumberOverflowException('Value exceeds the native integer range.') : null;
            }
            // The suffix is bounded even when the scale does not fit an int.
            // In that case PHP saturates the cast and the full suffix still
            // produces a magnitude that fromMagnitude rejects as overflow.
            $digits .= substr(str_repeat('0', $nativeDigits), 0, (int) $scaleMagnitude);
        }
        return self::fromMagnitude($digits, $sign < 0, $checked);
    }

    /**
     * Convert decimal magnitude after lexical/integrality validation.
     * @return ($checked is true ? int : int|null)
     * @throws NumberOverflowException
     */
    private static function fromMagnitude(string $digits, bool $negative, bool $checked): ?int
    {
        $digits = ltrim($digits, '0');
        if ($digits === '') {
            return 0;
        }
        $limit = $negative ? substr((string) PHP_INT_MIN, 1) : (string) PHP_INT_MAX;
        if (UnsignedDecimal::compare($digits, $limit) > 0) {
            return $checked ? throw new NumberOverflowException('Value exceeds the native integer range.') : null;
        }
        return (int) (($negative ? '-' : '') . $digits);
    }

    public static function tryParseInt(mixed $value): ?int
    {
        return is_int($value) ? $value : self::readInteger($value, false);
    }

    /**
     * Scale a decimal literal by an exact positive decimal integer before
     * narrowing to a native value. Integral lexemes retain native integers
     * whenever representable; decimal/exponent lexemes retain float.
     * The factor must be a nonzero unsigned decimal integer, not a float.
     * @throws InvalidNumberException|NumberOverflowException
     */
    public static function scaleDecimal(string $value, string $factor, bool $allowUnderflow = false): int|float
    {
        $integerLexeme = strpbrk($value, '.eE') === false;
        if ($factor === '1') {
            if ($integerLexeme) {
                $integer = self::tryParseInt($value);
                if ($integer !== null) {
                    return $integer;
                }
            }
            return self::parseFloat($value, $allowUnderflow);
        }

        $shortFloat = !$integerLexeme && strlen($value) <= self::LONG_FLOAT_INPUT_LENGTH;
        $factorLength = strlen($factor);

        // For a plain fractional lexeme, multiplying by an exact decimal
        // power of ten is equivalent to appending its decimal exponent.
        // The factor predicate also validates the complete factor grammar.
        // Integer lexemes and existing exponents do not use this shortcut.
        if ($shortFloat && $factorLength > 0 && $factor[$factorLength - 1] === '0'
            && $factor[0] === '1' && strspn($factor, '0', 1) === $factorLength - 1
            && strpbrk($value, 'eE') === false) {
            $scaled = trim($value, " \t\n\r\v\f") . 'e' . ($factorLength - 1);

            return self::parseFloat($scaled, $allowUnderflow);
        }

        self::validateScaleFactor($factor);

        // The entire lexeme length is a conservative upper bound on its
        // decimal digit count. Only products proven to fit use this path;
        // wider products retain the existing exact decimal algorithm.
        if ($integerLexeme && strlen($value) + $factorLength <= self::NATIVE_DECIMAL_DIGITS) {
            $integer = self::tryScaleNativeInteger($value, $factor);
            if ($integer !== null) {
                return $integer;
            }
        }

        // A positive exact power of two simply shifts the binary exponent.
        // For short literals rounded strictly above the smallest normal
        // magnitude, that shift commutes with nearest-even rounding.
        // At the normal/subnormal boundary there are additional rounding
        // points after scaling, so retain the exact decimal fallback there.
        if ($shortFloat && $factorLength <= self::NATIVE_DECIMAL_DIGITS) {
            $nativeFactor = (int) $factor;
            if (($nativeFactor & ($nativeFactor - 1)) === 0) {
                // The input is a bounded string and is_numeric is the
                // same decimal grammar check used by the general parser.
                if (!is_numeric($value)) {
                    throw new InvalidNumberException('Expected a finite decimal number.');
                }
                $source = (float) $value;
                if (abs($source) > PHP_FLOAT_MIN) {
                    $result = $source * $nativeFactor;
                    // A positive integral factor cannot rescue an
                    // overflowing source or underflow a normal value.
                    return is_finite($result)
                        ? $result
                        : self::finishDecimalFloat($result, false);
                }
            }
        }

        [$sign, $digits, $scale] = self::scaledDecimalParts($value, $factor);
        if ($integerLexeme) {
            $integer = self::integerFromParts($sign, $digits, $scale, false);
            if ($integer !== null) {
                return $integer;
            }
        }
        if ($sign === 0) {
            $negative = str_starts_with(ltrim($value, " \t\n\r\v\f"), '-');
            return $negative ? -0.0 : 0.0;
        }

        [$scaleSign, $scaleMagnitude] = $scale;
        $scaled = ($sign < 0 ? '-' : '') . $digits . 'e' . ($scaleSign < 0 ? '-' : '') . $scaleMagnitude;
        if (strlen($scaled) > self::LONG_FLOAT_INPUT_LENGTH) {
            return self::parseLongFloat($scaled, $allowUnderflow);
        }
        // The coefficient and exponent were validated and constructed above.
        // No second lexical validation or normalization is needed.
        return self::finishDecimalFloat((float) $scaled, !$allowUnderflow);
    }

    /**
     * Scale a decimal literal before checking exact integrality and range.
     * Fractional or overflowing scaled results never pass through binary64.
     * @throws InvalidNumberException|NumberOverflowException
     */
    public static function scaleDecimalToInt(string $value, string $factor): int
    {
        if ($factor === '1') {
            return self::parseInt($value);
        }
        self::validateScaleFactor($factor);
        if (strpbrk($value, '.eE') === false && strlen($value) + strlen($factor) <= self::NATIVE_DECIMAL_DIGITS) {
            $integer = self::tryScaleNativeInteger($value, $factor);
            if ($integer !== null) {
                return $integer;
            }
        }
        [$sign, $digits, $scale] = self::scaledDecimalParts($value, $factor);
        return self::integerFromParts($sign, $digits, $scale, true);
    }

    /**
     * The factor is already validated and both lexemes are length-bounded.
     * Preserve the general path's diagnostics on unsuccessful parsing.
     */
    private static function tryScaleNativeInteger(string $value, string $factor): ?int
    {
        $integer = self::tryParseInt($value);
        return $integer === null ? null : IntegerMath::tryNativeResult($integer * (int) $factor);
    }

    /**
     * Apply an exact positive integer factor without narrowing the exponent.
     * @return array{-1|0|1, string, array{-1|0|1, string}}
     */
    private static function scaledDecimalParts(string $value, string $factor): array
    {
        $normalized = NumericValueComparator::normalize($value);
        if ($normalized === null) {
            throw new InvalidNumberException('Expected a finite decimal number.');
        }
        [$sign, $digits, , $scale] = $normalized;
        if ($sign !== 0) {
            $digits = UnsignedDecimal::multiply($digits, $factor);
        }

        return [$sign, $digits, $scale];
    }

    /** @throws InvalidNumberException */
    private static function validateScaleFactor(string $factor): void
    {
        if ($factor === '' || $factor[0] === '0' || strspn($factor, '0123456789') !== strlen($factor)) {
            throw new InvalidNumberException('Expected a positive decimal integer scale factor.');
        }
    }

    /** Reject overflow and, for a known nonzero decimal, disallowed underflow. */
    private static function finishDecimalFloat(float $result, bool $rejectZero): float
    {
        if (!is_finite($result)) {
            throw new NumberOverflowException('Value exceeds the finite float range.');
        }
        if ($rejectZero && $result == 0.0) {
            throw new NumberOverflowException('Nonzero decimal underflows to zero.');
        }
        return $result;
    }

    /** Explicit approximate conversion to binary64; rejects overflow and, by default, nonzero underflow to zero.
     * @throws InvalidNumberException|NumberOverflowException
     */
    public static function parseFloat(mixed $value, bool $allowUnderflow = false): float
    {
        if (is_string($value)) {
            if (strlen($value) > self::LONG_FLOAT_INPUT_LENGTH) {
                return self::parseLongFloat($value, $allowUnderflow);
            }
            if (!is_numeric($value)) {
                throw new InvalidNumberException('Expected a finite decimal number.');
            }
            $result = (float) $value;
            if (is_finite($result) && ($allowUnderflow || $result != 0.0)) {
                return $result;
            }
            return self::finishDecimalFloat(
                $result,
                !$allowUnderflow && $result == 0.0 && NumericComparator::compare($value, 0) !== 0,
            );
        }

        if (!NumericComparator::isNumeric($value)) {
            throw new InvalidNumberException('Expected a finite decimal number.');
        }
        // The remaining accepted types are finite native numbers.
        return (float) $value;
    }

    /**
     * Normalize before native conversion so a large coefficient or fraction
     * cannot cancel against a clamped native decimal exponent.
     *
     * @throws InvalidNumberException|NumberOverflowException
     */
    private static function parseLongFloat(string $value, bool $allowUnderflow): float
    {
        $normalized = NumericValueComparator::normalize($value);
        if ($normalized === null) {
            throw new InvalidNumberException('Expected a finite decimal number.');
        }
        [$sign, $digits, [$orderSign, $orderMagnitude]] = $normalized;

        if ($sign === 0) {
            return str_starts_with(ltrim($value, " \t\n\r\v\f"), '-') ? -0.0 : 0.0;
        }

        // A nonzero normalized decimal with order above 309 overflows;
        // order below -323 is below half of the smallest subnormal.
        // Compare magnitudes before narrowing an arbitrary decimal exponent.
        if ($orderSign > 0 && UnsignedDecimal::compare($orderMagnitude, '309') > 0) {
            throw new NumberOverflowException('Value exceeds the finite float range.');
        }
        if ($orderSign < 0 && UnsignedDecimal::compare($orderMagnitude, '323') > 0) {
            if ($allowUnderflow) {
                return $sign < 0 ? -0.0 : 0.0;
            }
            throw new NumberOverflowException('Nonzero decimal underflows to zero.');
        }
        $order = $orderSign * (int) $orderMagnitude;

        // Every exact binary64 rounding midpoint is a dyadic with at most
        // 54 significant binary bits and denominator at most 2^1075
        // (or is an integer of at most 309 decimal digits).
        // Thus no midpoint has 800 significant decimal digits. Retain
        // a sticky nonzero digit after that prefix to stay on the same
        // side of every rounding boundary, including a distant tail
        // just above an exact midpoint.
        $limit = self::ROUNDING_SIGNIFICANT_DIGITS;
        if (strlen($digits) > $limit) {
            $sticky = strspn($digits, '0', $limit) !== strlen($digits) - $limit;
            $digits = substr($digits, 0, $limit) . ($sticky ? '1' : '');
        }

        $result = (float) (($sign < 0 ? '-' : '') . $digits[0] . '.' . substr($digits, 1) . 'e' . ($order - 1));
        if (!is_finite($result)) {
            throw new NumberOverflowException('Value exceeds the finite float range.');
        }
        if (!$allowUnderflow && $result == 0.0) {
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
