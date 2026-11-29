<?php

declare(strict_types=1);

namespace Componenta\Number;

use Componenta\Number\Exception\InvalidNumberException;
use Componenta\Number\Internal\IntegerParity;
use Componenta\Number\Internal\NumericValueComparator;

/**
 * Exact decimal ordering. Finite floats use their shortest round-trip decimal;
 * parity of an actual float instead uses its represented binary integer.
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
        return NumericValueComparator::compare($left, $right);
    }

    /** @return -1|0|1
     * @throws InvalidNumberException
     */
    public static function compare(int|float|string $left, int|float|string $right): int
    {
        return self::tryCompare($left, $right)
            ?? throw new InvalidNumberException('Expected finite decimal numbers.');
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

    /** @throws InvalidNumberException */
    public static function isMultipleOf(mixed $value, int|float|string $divisor): bool
    {
        return (new Divisor($divisor))->matches($value);
    }
}
