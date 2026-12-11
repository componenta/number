<?php

declare(strict_types=1);

namespace Componenta\Number\Internal;

/** @internal */
final class NumericValueComparator
{
    private function __construct()
    {
    }

    /**
     * @return -1|0|1|null Null when either value is not a supported finite numeric value.
     */
    public static function compare(mixed $left, mixed $right): ?int
    {
        if (is_int($left) && is_int($right)) {
            return $left <=> $right;
        }

        // Round-trip decimal representations of distinct finite floats are
        // strictly ordered: their decimal-to-binary rounding intervals do
        // not overlap. Mixed int/string comparisons still require normalization.
        if (is_float($left) && is_float($right)) {
            return is_finite($left) && is_finite($right) ? $left <=> $right : null;
        }

        $left = self::normalize($left);
        $right = self::normalize($right);

        if ($left === null || $right === null) {
            return null;
        }

        return self::compareNormalized($left, $right);
    }

    /**
     * @param array{-1|0|1, string, array{-1|0|1, string}, array{-1|0|1, string}} $left
     * @param array{-1|0|1, string, array{-1|0|1, string}, array{-1|0|1, string}} $right
     * @return -1|0|1
     */
    public static function compareNormalized(array $left, array $right): int
    {
        [$leftSign, $leftDigits, $leftOrder] = $left;
        [$rightSign, $rightDigits, $rightOrder] = $right;

        if ($leftSign !== $rightSign) {
            return $leftSign <=> $rightSign;
        }

        if ($leftSign === 0) {
            return 0;
        }

        $comparison = self::compareSignedInteger($leftOrder, $rightOrder);
        if ($comparison === 0) {
            $comparison = self::compareSignificands($leftDigits, $rightDigits);
        }

        return $leftSign * $comparison;
    }

    /**
     * Decide equal/negative-scale cases without factoring either operand.
     * A null result requests the prepared positive-scale factorization path.
     *
     * @param array{-1|0|1, string, array{-1|0|1, string}, array{-1|0|1, string}} $value
     * @param array{-1|0|1, string, array{-1|0|1, string}, array{-1|0|1, string}} $divisor
     */
    public static function tryMatchWithoutFactors(array $value, array $divisor): ?bool
    {
        [, $valueDigits, $valueOrder, $valueScale] = $value;
        [, $divisorDigits, $divisorOrder, $divisorScale] = $divisor;

        // A nonzero magnitude smaller than its divisor cannot have an
        // integral quotient. Compare arbitrary decimal exponents directly.
        $order = self::compareSignedInteger($valueOrder, $divisorOrder);
        if ($order < 0 || ($order === 0 && self::compareSignificands($valueDigits, $divisorDigits) < 0)) {
            return false;
        }

        [$valueDigits, $valueScale] = self::stripTrailingZeros($valueDigits, $valueScale);
        [$divisorDigits, $divisorScale] = self::stripTrailingZeros($divisorDigits, $divisorScale);
        $scaleOrder = self::compareSignedInteger($valueScale, $divisorScale);

        // Both coefficients are now nonzero and have no trailing zero.
        // A negative scale difference would require the numerator to be
        // divisible by 10, which is impossible. Equal scales need only
        // ordinary integer divisibility, even for a huge power of 2 or 5.
        return match ($scaleOrder) {
            -1 => false,
            0 => UnsignedDecimal::isDivisible($valueDigits, $divisorDigits),
            1 => null,
        };
    }

    /**
     * Prepares an already validated, non-zero divisor for repeated exact checks.
     *
     * @param array{-1|0|1, string, array{-1|0|1, string}, array{-1|0|1, string}} $divisor
     * @return array{int<0, max>, int<0, max>, string, array{-1|0|1, string}}
     */
    public static function prepareDivisor(array $divisor): array
    {
        [, $digits, , $scale] = $divisor;
        [$digits, $scale] = self::stripTrailingZeros($digits, $scale);
        [$twos, $coprime] = UnsignedDecimal::factorOut($digits, 2);
        [$fives, $coprime] = UnsignedDecimal::factorOut($coprime, 5);

        return [$twos, $fives, $coprime, $scale];
    }

    /**
     * Checks exact divisibility for a normalized, non-zero decimal value.
     *
     * @param array{-1|0|1, string, array{-1|0|1, string}, array{-1|0|1, string}} $value
     * @param array{int<0, max>, int<0, max>, string, array{-1|0|1, string}} $divisor
     */
    public static function isMultipleOfPrepared(array $value, array $divisor): bool
    {
        [, $valueDigits, , $valueScale] = $value;
        [$divisorTwos, $divisorFives, $coprimeDivisor, $divisorScale] = $divisor;

        [$valueDigits, $valueScale] = self::stripTrailingZeros($valueDigits, $valueScale);
        if (!UnsignedDecimal::isDivisible($valueDigits, $coprimeDivisor)) {
            return false;
        }

        // A sufficiently large decimal shift supplies every missing factor
        // of two and five. Avoid scanning/factoring the numerator in that case.
        $sufficientScale = self::addSmallInteger($divisorScale, max($divisorTwos, $divisorFives));
        if (self::compareSignedInteger($valueScale, $sufficientScale) >= 0) {
            return true;
        }

        [$valueTwos] = UnsignedDecimal::factorOut($valueDigits, 2, $divisorTwos);
        [$valueFives] = UnsignedDecimal::factorOut($valueDigits, 5, $divisorFives);
        $requiredPowerOfTen = max(
            0,
            $divisorTwos - $valueTwos,
            $divisorFives - $valueFives,
        );

        $minimumValueScale = self::addSmallInteger($divisorScale, $requiredPowerOfTen);

        return self::compareSignedInteger($valueScale, $minimumValueScale) >= 0;
    }

    /** @phpstan-assert-if-true =int|float|string $value */
    public static function isValid(mixed $value): bool
    {
        return is_int($value)
            || (is_float($value) && is_finite($value))
            || (is_string($value) && self::matchString($value) !== null);
    }

    /**
     * @return array{-1|0|1, string, array{-1|0|1, string}, array{-1|0|1, string}}|null
     */
    public static function normalize(mixed $value): ?array
    {
        if (is_int($value)) {
            if ($value === 0) {
                return [0, '0', [0, '0'], [0, '0']];
            }

            $digits = ltrim((string) $value, '-');

            return [$value < 0 ? -1 : 1, $digits, [1, (string) strlen($digits)], [0, '0']];
        }

        if (is_float($value)) {
            if (!is_finite($value)) {
                return null;
            }

            $number = FloatDecimalString::from($value);
        } elseif (is_string($value)) {
            $number = $value;
        } else {
            return null;
        }

        $matches = self::matchString($number);

        if ($matches === null) {
            return null;
        }

        $sign = str_starts_with($matches[0], '-') ? -1 : 1;

        if ($matches[1] !== null) {
            $integer = $matches[1];
            $fraction = $matches[2] ?? '';
        } else {
            $integer = '0';
            $fraction = $matches[3] ?? '';
        }

        $digits = ltrim($integer . $fraction, '0');

        if ($digits === '') {
            return [0, '0', [0, '0'], [0, '0']];
        }

        if ($matches[4] === null) {
            // With no explicit exponent, both values are differences of
            // native string lengths, so arbitrary decimal arithmetic is
            // unnecessary. The normalized representation is unchanged.
            $places = strlen($fraction);
            $decimalOrder = strlen($digits) - $places;
            return [
                $sign, $digits,
                [$decimalOrder <=> 0, (string) abs($decimalOrder)],
                [$places === 0 ? 0 : -1, (string) $places],
            ];
        }

        $exponent = self::parseSignedInteger($matches[4]);
        $scale = self::addSmallInteger($exponent, -strlen($fraction));
        $order = self::addSmallInteger($scale, strlen($digits));

        return [$sign, $digits, $order, $scale];
    }

    /**
     * Matches the shared decimal grammar, allowing only PHP numeric whitespace.
     *
     * @return array{non-empty-string, ?string, ?string, ?string, ?string}|null
     */
    public static function matchString(string $value): ?array
    {
        $value = trim($value, " \t\n\r\v\f");
        $length = strlen($value);

        if ($length === 0) {
            return null;
        }

        $position = $value[0] === '+' || $value[0] === '-' ? 1 : 0;
        $integerLength = strspn($value, '0123456789', $position);
        $integer = $integerLength === 0 ? null : substr($value, $position, $integerLength);
        $position += $integerLength;
        $fraction = null;
        $leadingFraction = null;
        $exponent = null;

        if ($position < $length && $value[$position] === '.') {
            $position++;
            $fractionLength = strspn($value, '0123456789', $position);

            if ($integer === null) {
                if ($fractionLength === 0) {
                    return null;
                }

                $leadingFraction = substr($value, $position, $fractionLength);
            } else {
                $fraction = substr($value, $position, $fractionLength);
            }

            $position += $fractionLength;
        }

        if ($integer === null && $leadingFraction === null) {
            return null;
        }

        if ($position < $length && ($value[$position] === 'e' || $value[$position] === 'E')) {
            $exponentStart = ++$position;

            if ($position < $length && ($value[$position] === '+' || $value[$position] === '-')) {
                $position++;
            }

            $exponentLength = strspn($value, '0123456789', $position);

            if ($exponentLength === 0) {
                return null;
            }

            $position += $exponentLength;
            $exponent = substr($value, $exponentStart, $position - $exponentStart);
        }

        return $position === $length
            ? [$value, $integer, $fraction, $leadingFraction, $exponent]
            : null;
    }

    /**
     * @param array{-1|0|1, string} $scale
     * @return array{string, array{-1|0|1, string}}
     */
    private static function stripTrailingZeros(string $digits, array $scale): array
    {
        $stripped = rtrim($digits, '0');
        $count = strlen($digits) - strlen($stripped);

        return [$stripped, self::addSmallInteger($scale, $count)];
    }

    /** @return array{-1|0|1, string} */
    private static function parseSignedInteger(?string $value): array
    {
        if ($value === null || $value === '') {
            return [0, '0'];
        }

        $negative = $value[0] === '-';

        if ($value[0] === '+' || $negative) {
            $value = substr($value, 1);
        }

        $magnitude = ltrim($value, '0');

        if ($magnitude === '') {
            return [0, '0'];
        }

        return [$negative ? -1 : 1, $magnitude];
    }

    /**
     * @param array{-1|0|1, string} $value
     * @return array{-1|0|1, string}
     */
    private static function addSmallInteger(array $value, int $delta): array
    {
        if ($delta === 0) {
            return $value;
        }

        [$sign, $magnitude] = $value;
        $deltaSign = $delta < 0 ? -1 : 1;
        $deltaMagnitude = (string) abs($delta);

        if ($sign === 0) {
            return [$deltaSign, $deltaMagnitude];
        }

        if ($sign === $deltaSign) {
            return [$sign, UnsignedDecimal::add($magnitude, $deltaMagnitude)];
        }

        $comparison = UnsignedDecimal::compare($magnitude, $deltaMagnitude);

        if ($comparison === 0) {
            return [0, '0'];
        }

        if ($comparison > 0) {
            return [$sign, UnsignedDecimal::subtract($magnitude, $deltaMagnitude)];
        }

        return [$deltaSign, UnsignedDecimal::subtract($deltaMagnitude, $magnitude)];
    }

    /**
     * @param array{-1|0|1, string} $left
     * @param array{-1|0|1, string} $right
     * @return -1|0|1
     */
    private static function compareSignedInteger(array $left, array $right): int
    {
        [$leftSign, $leftMagnitude] = $left;
        [$rightSign, $rightMagnitude] = $right;

        if ($leftSign !== $rightSign) {
            return $leftSign <=> $rightSign;
        }

        if ($leftSign === 0) {
            return 0;
        }

        $comparison = UnsignedDecimal::compare($leftMagnitude, $rightMagnitude);

        return $leftSign * $comparison;
    }

    /** @return -1|0|1 */
    private static function compareSignificands(string $left, string $right): int
    {
        $leftLength = strlen($left);
        $rightLength = strlen($right);
        if ($leftLength === $rightLength) {
            return strcmp($left, $right) <=> 0;
        }

        // Equal decimal orders align the leading digits. Compare their
        // common prefix, then treat missing trailing digits as zero.
        // Native string operations avoid per-byte PHP loops and padding.
        $commonLength = min($leftLength, $rightLength);
        $order = strncmp($left, $right, $commonLength) <=> 0;
        if ($order !== 0) {
            return $order;
        }

        if ($leftLength > $rightLength) {
            return strspn($left, '0', $commonLength) === $leftLength - $commonLength ? 0 : 1;
        }

        return strspn($right, '0', $commonLength) === $rightLength - $commonLength ? 0 : -1;
    }
}
