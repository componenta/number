<?php

declare(strict_types=1);

namespace Componenta\Number;

use Componenta\Number\Exception\InvalidNumberException;
use Componenta\Number\Exception\NumberResourceLimitException;
use Componenta\Number\Internal\IntegerParity;
use Componenta\Number\Internal\NumericValueComparator;

/**
 * Two explicit numeric representations: decimal comparison (canonical
 * round-trip text for floats), and exact comparison of native operands.
 * Integrality and parity always use the represented native value.
 */
final class NumericComparator
{
    private function __construct() {}

    /** @phpstan-assert-if-true =int|float|string $value */
    public static function isNumeric(mixed $value): bool
    {
        return NumericValueComparator::isValid($value);
    }

    /** @return -1|0|1|null */
    public static function tryCompare(mixed $left, mixed $right): ?int
    {
        return self::tryCompareDecimal($left, $right);
    }

    /** @return -1|0|1|null */
    public static function tryCompareDecimal(mixed $left, mixed $right): ?int
    {
        return NumericValueComparator::compare($left, $right);
    }

    /** Decimal ordering (compatibility alias for compareDecimal).
     * @return -1|0|1
     * @throws InvalidNumberException
     */
    public static function compare(int|float|string $left, int|float|string $right): int
    {
        return self::compareDecimal($left, $right);
    }

    /** Compare decimal values, using shortest round-trip decimal text for floats.
     * @return -1|0|1
     * @throws InvalidNumberException
     */
    public static function compareDecimal(int|float|string $left, int|float|string $right): int
    {
        return self::tryCompareDecimal($left, $right)
            ?? throw new InvalidNumberException('Expected finite decimal numbers.');
    }

    /** Exact order of represented native values, without integer-to-float rounding.
     * @return -1|0|1
     * @throws InvalidNumberException
     */
    public static function compareNative(int|float $left, int|float $right): int
    {
        return self::tryCompareNative($left, $right)
            ?? throw new InvalidNumberException('Expected finite native numbers.');
    }

    /** @return -1|0|1|null */
    public static function tryCompareNative(mixed $left, mixed $right): ?int
    {
        if ((!is_int($left) && (!is_float($left) || !is_finite($left)))
            || (!is_int($right) && (!is_float($right) || !is_finite($right)))) {
            return null;
        }
        if (is_int($left) && is_float($right)) {
            return self::compareIntegerToFloat($left, $right);
        }
        if (is_float($left) && is_int($right)) {
            return -self::compareIntegerToFloat($right, $left);
        }
        return $left <=> $right;
    }

    /** @return -1|0|1 */
    private static function compareIntegerToFloat(int $integer, float $floating): int
    {
        if (PHP_INT_SIZE === 4) {
            // Every 32-bit integer is exactly representable as a binary64 float.
            return (float) $integer <=> $floating;
        }

        // The 64-bit lower and exclusive upper bounds are exactly
        // representable powers of two.
        if ($floating < (float) PHP_INT_MIN) {
            return 1;
        }
        if ($floating >= -(float) PHP_INT_MIN) {
            return -1;
        }

        // Truncation is safe in this interval. A nonintegral float has
        // an exactly representable truncated integer, so the second
        // comparison cannot lose information.
        $truncated = (int) $floating;

        return ($integer <=> $truncated) ?: ((float) $truncated <=> $floating);
    }

    public static function isIntegral(mixed $value): bool
    {
        return IntegerParity::of($value) !== null;
    }

    public static function isEven(mixed $value): bool
    {
        return IntegerParity::of($value) === 0;
    }

    public static function isOdd(mixed $value): bool
    {
        return IntegerParity::of($value) === 1;
    }

    /** @throws InvalidNumberException|NumberResourceLimitException */
    public static function isMultipleOf(
        mixed $value,
        int|float|string $divisor,
        ?int $maxInputLength = Divisor::DEFAULT_MAX_INPUT_LENGTH,
    ): bool {
        return (new Divisor($divisor, $maxInputLength))->matches($value);
    }
}
