<?php

declare(strict_types=1);

namespace Componenta\Number;

use Componenta\Number\Exception\InvalidNumberException;
use Componenta\Number\Exception\NumberDivisionByZeroException;
use Componenta\Number\Exception\NumberDomainException;
use Componenta\Number\Exception\NumberOverflowException;
use Componenta\Number\Internal\NumericEncoding;
use Componenta\Number\Internal\FloatDecimalString;

/**
 * Native finite numeric value. Integer-only arithmetic is checked; operations
 * involving floats and ordinary division use approximate binary64 semantics.
 */
final readonly class Number implements \Stringable, \JsonSerializable
{
    /** @throws InvalidNumberException */
    public function __construct(public int|float $value)
    {
        if (is_float($value)) {
            FloatMath::requireFinite($value);
        }
    }

    /** @throws InvalidNumberException|NumberOverflowException */
    public static function from(mixed $value): self
    {
        return $value instanceof self ? $value : new self(NumberParser::parse($value));
    }

    /** @throws InvalidNumberException|NumberOverflowException */
    public function add(int|float|self $other): self
    {
        $b = self::unwrap($other);
        return new self(is_int($this->value) && is_int($b)
            ? IntegerMath::checkedAdd($this->value, $b) : FloatMath::add($this->value, $b));
    }

    /** @throws InvalidNumberException|NumberOverflowException */
    public function subtract(int|float|self $other): self
    {
        $b = self::unwrap($other);
        return new self(is_int($this->value) && is_int($b)
            ? IntegerMath::checkedSubtract($this->value, $b) : FloatMath::subtract($this->value, $b));
    }

    /** @throws InvalidNumberException|NumberOverflowException */
    public function multiply(int|float|self $other): self
    {
        $b = self::unwrap($other);
        return new self(is_int($this->value) && is_int($b)
            ? IntegerMath::checkedMultiply($this->value, $b) : FloatMath::multiply($this->value, $b));
    }

    /** @throws InvalidNumberException|NumberDivisionByZeroException|NumberOverflowException */
    public function divide(int|float|self $other): self
    {
        return new self(FloatMath::divide($this->value, self::unwrap($other)));
    }

    /** @throws InvalidNumberException|NumberDivisionByZeroException|NumberOverflowException */
    public function integerDivide(int|float|self $other): self
    {
        return new self(IntegerMath::divide($this->toInt(), NumberParser::parseInt(self::unwrap($other))));
    }

    /** @throws InvalidNumberException|NumberDivisionByZeroException */
    public function remainder(int|float|self $other): self
    {
        $b = self::unwrap($other);
        return new self(is_int($this->value) && is_int($b)
            ? IntegerMath::remainder($this->value, $b) : FloatMath::remainder($this->value, $b));
    }

    /** @throws InvalidNumberException|NumberDivisionByZeroException|NumberOverflowException */
    public function modulo(int|float|self $other): self
    {
        return new self(IntegerMath::modulo($this->toInt(), NumberParser::parseInt(self::unwrap($other))));
    }

    /** @throws InvalidNumberException|NumberDomainException|NumberDivisionByZeroException|NumberOverflowException */
    public function power(int|float|self $exponent): self
    {
        $b = self::unwrap($exponent);
        return new self(is_int($this->value) && is_int($b) && $b >= 0
            ? IntegerMath::checkedPower($this->value, $b) : FloatMath::power($this->value, $b));
    }

    /** @throws NumberOverflowException */
    public function negate(): self
    {
        return new self(is_int($this->value) ? IntegerMath::negate($this->value) : -$this->value);
    }

    /** @throws NumberOverflowException */
    public function abs(): self
    {
        return new self(is_int($this->value) ? IntegerMath::abs($this->value) : abs($this->value));
    }

    /** @throws NumberDomainException */
    public function sqrt(): self
    {
        return new self(FloatMath::sqrt($this->value));
    }

    public function cbrt(): self
    {
        return new self(FloatMath::cbrt($this->value));
    }

    /** @throws NumberOverflowException */
    public function round(int $precision = 0, \RoundingMode $mode = \RoundingMode::HalfAwayFromZero): self
    {
        return new self(is_int($this->value)
            ? IntegerMath::round($this->value, $precision, $mode)
            : FloatMath::round($this->value, $precision, $mode));
    }

    public function floor(): self
    {
        return is_int($this->value) ? $this : new self(floor($this->value));
    }

    public function ceil(): self
    {
        return is_int($this->value) ? $this : new self(ceil($this->value));
    }

    /** Remove the fractional part without forcing a float into the integer range. */
    public function trunc(): self
    {
        return $this->value < 0 ? $this->ceil() : $this->floor();
    }

    /** @return -1|0|1
     * @throws InvalidNumberException */
    public function compareTo(int|float|self $other): int
    {
        return NumericComparator::compare($this->value, self::unwrap($other));
    }

    /** @throws InvalidNumberException */
    public function equals(int|float|self $other): bool
    {
        return $this->compareTo($other) === 0;
    }

    public function isInteger(): bool { return is_int($this->value); }
    public function isFloat(): bool { return is_float($this->value); }
    public function isIntegral(): bool { return NumericComparator::isIntegral($this->value); }
    public function isEven(): bool { return NumericComparator::isEven($this->value); }
    public function isOdd(): bool { return NumericComparator::isOdd($this->value); }
    public function isZero(): bool { return $this->value == 0; }
    public function isPositive(): bool { return $this->value > 0; }
    public function isNegative(): bool { return $this->value < 0; }
    public function sign(): int { return $this->value <=> 0; }

    /** @throws InvalidNumberException|NumberOverflowException */
    public function toInt(): int { return NumberParser::parseInt($this->value); }
    public function toFloat(): float { return (float) $this->value; }
    public function jsonSerialize(): int|float { return $this->value; }

    public function __toString(): string
    {
        if (is_int($this->value)) {
            return (string) $this->value;
        }

        $decimal = FloatDecimalString::from($this->value);
        // Keep the native type when the strict parser reads our text back.
        return strpbrk($decimal, '.eE') === false ? $decimal . '.0' : $decimal;
    }

    public function __serialize(): array { return [NumericEncoding::encode($this->value)]; }

    /** @param array<array-key, mixed> $data
     * @throws InvalidNumberException
     */
    public function __unserialize(array $data): void
    {
        if (!array_is_list($data) || count($data) !== 1) {
            throw new InvalidNumberException('Invalid serialized number.');
        }
        $value = NumericEncoding::decode($data[0]);
        if (is_string($value)) {
            throw new InvalidNumberException('Invalid serialized number.');
        }
        $this->__construct($value);
    }

    private static function unwrap(int|float|self $value): int|float
    {
        return $value instanceof self ? $value->value : $value;
    }
}
