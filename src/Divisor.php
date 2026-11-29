<?php

declare(strict_types=1);

namespace Componenta\Number;

use Componenta\Number\Exception\InvalidNumberException;
use Componenta\Number\Internal\Binary64Arithmetic;
use Componenta\Number\Internal\NumericEncoding;
use Componenta\Number\Internal\NumericValueComparator;

/** Prepared immutable numeric constraint for repeated checks. */
final class Divisor
{
    private const float MAXIMUM_QUOTIENT = 9_007_199_254_740_992.0;
    private const float ABSOLUTE_TOLERANCE = 1.0e-9;
    private const float RELATIVE_TOLERANCE = 8.0 * PHP_FLOAT_EPSILON;

    /** @var array{-1|0|1, string, array{-1|0|1, string}, array{-1|0|1, string}} */
    private readonly array $normalizedDivisor;
    /** @var array{int, int, string, array{-1|0|1, string}}|null */
    private ?array $preparedDivisor = null;

    /** @throws InvalidNumberException */
    public function __construct(public readonly int|float|string $divisor)
    {
        $normalized = NumericValueComparator::normalize($divisor);
        if ($normalized === null || $normalized[0] === 0) {
            throw new InvalidNumberException('Divisor must be a finite non-zero decimal.');
        }
        $this->normalizedDivisor = $normalized;
    }

    public function matches(mixed $value): bool
    {
        if (is_int($value) && is_int($this->divisor)) {
            return $value % $this->divisor === 0;
        }

        $normalized = NumericValueComparator::normalize($value);
        if ($normalized === null) {
            return false;
        }
        if ($normalized[0] === 0) {
            return true;
        }

        $this->preparedDivisor ??= NumericValueComparator::prepareDivisor($this->normalizedDivisor);
        return NumericValueComparator::isMultipleOfPrepared($normalized, $this->preparedDivisor);
    }

    /**
     * Exact decimal match first, then a strictly bounded binary64 quotient
     * tolerance for an actual finite float and a round-trip-safe divisor.
     */
    public function matchesApproximately(mixed $value): bool
    {
        return $this->matches($value) || (is_float($value) && is_finite($value) && $this->acceptFloat($value));
    }

    public function __serialize(): array
    {
        return [NumericEncoding::encode($this->divisor)];
    }

    /** @param array<array-key, mixed> $data
     * @throws InvalidNumberException
     */
    public function __unserialize(array $data): void
    {
        if (!array_is_list($data) || count($data) !== 1) {
            throw new InvalidNumberException('Invalid serialized divisor.');
        }
        $this->__construct(NumericEncoding::decode($data[0]));
    }

    private function acceptFloat(float $value): bool
    {
        // The strict parser also handles large decimal coefficients
        // whose exponents compensate them before binary64 conversion.
        $divisor = NumberParser::tryParseFloat($this->divisor);

        if ($divisor === null || $divisor == 0.0) {
            return false;
        }

        // The tolerance compensates for rounding in the tested float, not
        // for loss of precision when converting an exact configured divisor.
        $normalizedFloatDivisor = NumericValueComparator::normalize($divisor);

        if ($normalizedFloatDivisor === null
            || NumericValueComparator::compareNormalized($normalizedFloatDivisor, $this->normalizedDivisor) !== 0
        ) {
            return false;
        }

        $quotient = abs($value / $divisor);
        if (!is_finite($quotient) || $quotient > self::MAXIMUM_QUOTIENT) {
            return false;
        }

        // An already integral binary64 quotient must not pass through
        // round(): the candidate is selected without a large-value offset.
        $floor = floor($quotient);
        $nearest = $quotient - $floor < 0.5 ? $floor : $floor + 1.0;
        if ($nearest === 0.0) {
            return false;
        }

        return Binary64Arithmetic::isWithinQuotientTolerance(
            $value,
            $divisor,
            $nearest,
            self::ABSOLUTE_TOLERANCE,
            self::RELATIVE_TOLERANCE,
            self::MAXIMUM_QUOTIENT,
        );
    }
}
