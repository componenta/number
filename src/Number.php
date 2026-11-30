<?php

declare(strict_types=1);

namespace Componenta\Number;

use Componenta\Number\Exception\InvalidNumberException;
use Componenta\Number\Exception\NumberDivisionByZeroException;
use Componenta\Number\Exception\NumberDomainException;
use Componenta\Number\Exception\NumberOverflowException;
use Componenta\Number\Internal\NumericEncoding;
use Componenta\Number\Internal\Binary64Arithmetic;
use Componenta\Number\Internal\FloatDecimalString;

/**
 * Native finite numeric value. Integer-only arithmetic is checked; operations
 * involving floats and ordinary division round the represented operands to
 * binary64 at the result; lossy integer conversion is avoided.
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
        if (is_int($this->value) && is_int($b)) {
            return new self(IntegerMath::checkedAdd($this->value, $b));
        }
        if ($this->needsExactArithmetic($b)) {
            return new self(FloatMath::finiteResult(Binary64Arithmetic::addNative($this->value, $b)));
        }
        return new self(FloatMath::add($this->value, $b));
    }

    /** @throws InvalidNumberException|NumberOverflowException */
    public function subtract(int|float|self $other): self
    {
        $b = self::unwrap($other);
        if (is_int($this->value) && is_int($b)) {
            return new self(IntegerMath::checkedSubtract($this->value, $b));
        }
        if ($this->needsExactArithmetic($b)) {
            return new self(FloatMath::finiteResult(Binary64Arithmetic::subtractNative($this->value, $b)));
        }
        return new self(FloatMath::subtract($this->value, $b));
    }

    /** @throws InvalidNumberException|NumberOverflowException */
    public function multiply(int|float|self $other): self
    {
        $b = self::unwrap($other);
        if (is_int($this->value) && is_int($b)) {
            return new self(IntegerMath::checkedMultiply($this->value, $b));
        }
        if ($this->needsExactArithmetic($b)) {
            return new self(FloatMath::finiteResult(Binary64Arithmetic::multiplyNative($this->value, $b)));
        }
        return new self(FloatMath::multiply($this->value, $b));
    }

    /** @throws InvalidNumberException|NumberDivisionByZeroException|NumberOverflowException */
    public function divide(int|float|self $other): self
    {
        $b = self::unwrap($other);
        if ($this->needsExactArithmetic($b)) {
            if ($b == 0) {
                throw new NumberDivisionByZeroException('Division by zero.');
            }
            return new self(FloatMath::finiteResult(Binary64Arithmetic::divideNative($this->value, $b)));
        }
        return new self(FloatMath::divide($this->value, $b));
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
        if (is_int($this->value) && is_int($b)) {
            return new self(IntegerMath::remainder($this->value, $b));
        }
        if ($this->needsExactArithmetic($b)) {
            if ($b == 0) {
                throw new NumberDivisionByZeroException('Division by zero.');
            }
            return new self(Binary64Arithmetic::remainderNative($this->value, $b));
        }
        return new self(FloatMath::remainder($this->value, $b));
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
        if (is_int($this->value) && is_int($b) && $b >= 0) {
            return new self(IntegerMath::checkedPower($this->value, $b));
        }
        if (is_int($this->value) && Binary64Arithmetic::losesIntegerPrecision($this->value)) {
            if (is_float($b)) {
                FloatMath::requireFinite($b);
            }
            $base = $this->value;
            if (is_float($b) && floor($b) !== $b) {
                if ($base < 0) {
                    throw new NumberDomainException('Fractional power of a negative base.');
                }
                $result = floor(2.0 * $b) === 2.0 * $b
                    ? Binary64Arithmetic::halfIntegerPower($base, $b)
                    : Binary64Arithmetic::fractionalPower($base, $b);
            } else {
                // A lossy integer cannot be PHP_INT_MIN, which is an exact
                // power of two, so taking its positive magnitude is safe.
                $result = Binary64Arithmetic::integerPower(abs($base), $b);
                $odd = is_int($b) ? $b % 2 !== 0 : fmod($b, 2.0) !== 0.0;
                if ($base < 0 && $odd) {
                    $result = -$result;
                }
            }
            return new self(FloatMath::finiteResult($result));
        }
        return new self(FloatMath::power($this->value, $b));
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
        if (is_int($this->value) && $this->value > 0 && Binary64Arithmetic::losesIntegerPrecision($this->value)) {
            return new self(Binary64Arithmetic::sqrtInteger($this->value));
        }
        return new self(FloatMath::sqrt($this->value));
    }

    public function cbrt(): self
    {
        return new self(Binary64Arithmetic::cubeRoot($this->value));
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
        return NumericComparator::compareNative($this->value, self::unwrap($other));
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

    private function needsExactArithmetic(int|float $other): bool
    {
        if (!Binary64Arithmetic::losesIntegerPrecision($this->value)
            && !Binary64Arithmetic::losesIntegerPrecision($other)) {
            return false;
        }
        if (is_float($other)) {
            FloatMath::requireFinite($other);
        }
        return true;
    }

    private static function unwrap(int|float|self $value): int|float
    {
        return $value instanceof self ? $value->value : $value;
    }
}
