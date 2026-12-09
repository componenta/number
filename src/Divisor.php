<?php

declare(strict_types=1);

namespace Componenta\Number;

use Componenta\Number\Exception\InvalidNumberException;
use Componenta\Number\Exception\NumberResourceLimitException;
use Componenta\Number\Internal\Binary64Arithmetic;
use Componenta\Number\Internal\NumericEncoding;
use Componenta\Number\Internal\NumericValueComparator;

/** Prepared immutable numeric constraint for repeated checks. */
final class Divisor
{
    /** Default maximum byte length of each decimal string operand. */
    public const int DEFAULT_MAX_INPUT_LENGTH = 4096;

    private const float MAXIMUM_QUOTIENT = 9_007_199_254_740_992.0;
    private const float ABSOLUTE_TOLERANCE = 1.0e-9;
    private const float RELATIVE_TOLERANCE = 8.0 * PHP_FLOAT_EPSILON;

    /** @var array{-1|0|1, string, array{-1|0|1, string}, array{-1|0|1, string}} */
    private readonly array $normalizedDivisor;
    /** @var array{int<0, max>, int<0, max>, string, array{-1|0|1, string}}|null */
    private ?array $preparedDivisor = null;

    /**
     * Set maxInputLength to null only for explicitly trusted unlimited input.
     * @throws InvalidNumberException|NumberResourceLimitException
     */
    public function __construct(
        public readonly int|float|string $divisor,
        public readonly ?int $maxInputLength = self::DEFAULT_MAX_INPUT_LENGTH,
    ) {
        if ($maxInputLength !== null && $maxInputLength <= 0) {
            throw new InvalidNumberException('Maximum input length must be positive or null.');
        }
        $this->checkInputLength($divisor);
        $normalized = NumericValueComparator::normalize($divisor);
        if ($normalized === null || $normalized[0] === 0) {
            throw new InvalidNumberException('Divisor must be a finite non-zero decimal.');
        }
        $this->normalizedDivisor = $normalized;
    }

    /** @throws NumberResourceLimitException */
    public function matches(mixed $value): bool
    {
        $this->checkInputLength($value);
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

        $direct = NumericValueComparator::tryMatchWithoutFactors($normalized, $this->normalizedDivisor);
        if ($direct !== null) {
            return $direct;
        }

        $this->preparedDivisor ??= NumericValueComparator::prepareDivisor($this->normalizedDivisor);

        return NumericValueComparator::isMultipleOfPrepared($normalized, $this->preparedDivisor);
    }

    /**
     * Exact decimal match first, then a strictly bounded binary64 quotient
     * tolerance for an actual finite float and a round-trip-safe divisor.
     * The optional rounded-quotient policy also accepts native reconstruction
     * equality and uses the tolerance on the rounded quotient instead.
     * @throws NumberResourceLimitException
     */
    public function matchesApproximately(mixed $value, bool $useRoundedQuotient = false): bool
    {
        return $this->matches($value)
            || (is_float($value) && is_finite($value) && $this->acceptFloat($value, $useRoundedQuotient));
    }

    public function __serialize(): array
    {
        return [NumericEncoding::encode($this->divisor), $this->maxInputLength];
    }

    /** @param array<array-key, mixed> $data
     * @throws InvalidNumberException|NumberResourceLimitException
     */
    public function __unserialize(array $data): void
    {
        if (!array_is_list($data) || (count($data) !== 1 && count($data) !== 2)) {
            throw new InvalidNumberException('Invalid serialized divisor.');
        }
        // Legacy one-field payloads receive the bounded default. An explicit
        // null in the new layout is retained for trusted unlimited input.
        $limit = count($data) === 1 ? self::DEFAULT_MAX_INPUT_LENGTH : $data[1];
        if ($limit !== null && !is_int($limit)) {
            throw new InvalidNumberException('Invalid serialized divisor limit.');
        }
        $this->__construct(NumericEncoding::decode($data[0]), $limit);
    }

    /** @throws NumberResourceLimitException */
    private function checkInputLength(mixed $value): void
    {
        if (is_string($value) && $this->maxInputLength !== null && strlen($value) > $this->maxInputLength) {
            throw new NumberResourceLimitException('Decimal divisibility input exceeds the configured byte length.');
        }
    }

    private function acceptFloat(float $value, bool $useRoundedQuotient): bool
    {
        // The strict parser also handles large decimal coefficients
        // whose exponents compensate them before binary64 conversion.
        // Rounded-quotient consumers retain native scalar conversion.
        $divisor = $useRoundedQuotient
            ? (float) $this->divisor
            : NumberParser::tryParseFloat($this->divisor);

        if ($divisor === null || !is_finite($divisor) || $divisor == 0.0) {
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
        if (!is_finite($quotient) || abs($quotient) > self::MAXIMUM_QUOTIENT) {
            return false;
        }

        if ($useRoundedQuotient) {
            $nearest = round($quotient);
            if ($nearest == 0.0) {
                return false;
            }
            if (($nearest * $divisor) === $value) {
                return true;
            }

            $tolerance = min(self::ABSOLUTE_TOLERANCE, PHP_FLOAT_EPSILON * max(1.0, abs($quotient)) * 8);

            return abs($quotient - $nearest) <= $tolerance;
        }

        $quotient = abs($quotient);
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
