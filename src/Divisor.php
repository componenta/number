<?php

declare(strict_types=1);

namespace Componenta\Number;

use Componenta\Number\Exception\InvalidNumberException;
use Componenta\Number\Internal\NumericEncoding;
use Componenta\Number\Internal\NumericValueComparator;

/** Prepared immutable numeric constraint for repeated checks. */
final class Divisor
{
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

    /** Exact first; only an actual finite float may use Filter's bounded tolerance. */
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
        $divisor = (float) $this->divisor;

        if (!is_finite($divisor) || $divisor == 0.0) {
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

        $quotient = $value / $divisor;

        if (!is_finite($quotient)) {
            return false;
        }

        if (abs($quotient) > 9_007_199_254_740_992.0) {
            return false;
        }

        $nearestInteger = round($quotient);

        if ($nearestInteger == 0.0) {
            return false;
        }

        if (($nearestInteger * $divisor) === $value) {
            return true;
        }

        $scaledTolerance = PHP_FLOAT_EPSILON * max(1.0, abs($quotient)) * 8;
        $tolerance = min(1.0e-9, $scaledTolerance);

        return abs($quotient - $nearestInteger) <= $tolerance;
    }
}
