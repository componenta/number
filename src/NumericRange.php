<?php

declare(strict_types=1);

namespace Componenta\Number;

use Componenta\Number\Exception\InvalidNumberException;
use Componenta\Number\Internal\NumericEncoding;
use Componenta\Number\Internal\NumericValueComparator;

/** Non-empty decimal interval; closed by default. Bounds are normalized once. */
final readonly class NumericRange
{
    /** @var array{-1|0|1, string, array{-1|0|1, string}, array{-1|0|1, string}} */
    private array $lower;
    /** @var array{-1|0|1, string, array{-1|0|1, string}, array{-1|0|1, string}} */
    private array $upper;

    /** @throws InvalidNumberException */
    public function __construct(
        public int|float|string $minimum,
        public int|float|string $maximum,
        public bool $includeMinimum = true,
        public bool $includeMaximum = true,
    ) {
        $lower = NumericValueComparator::normalize($minimum);
        $upper = NumericValueComparator::normalize($maximum);
        if ($lower === null || $upper === null) {
            throw new InvalidNumberException('Bounds must be finite decimal values.');
        }
        $order = NumericValueComparator::compareNormalized($lower, $upper);
        if ($order > 0 || ($order === 0 && (!$includeMinimum || !$includeMaximum))) {
            throw new InvalidNumberException('Range must be ordered and non-empty.');
        }
        $this->lower = $lower;
        $this->upper = $upper;
    }

    public function contains(mixed $value): bool
    {
        if ((is_int($value) && is_int($this->minimum) && is_int($this->maximum))
            || (is_float($value) && is_float($this->minimum) && is_float($this->maximum) && is_finite($value))) {
            $lower = $value <=> $this->minimum;
            $upper = $value <=> $this->maximum;
        } else {
            $normalized = NumericValueComparator::normalize($value);
            if ($normalized === null) {
                return false;
            }
            $lower = NumericValueComparator::compareNormalized($normalized, $this->lower);
            $upper = NumericValueComparator::compareNormalized($normalized, $this->upper);
        }
        return ($lower > 0 || ($lower === 0 && $this->includeMinimum))
            && ($upper < 0 || ($upper === 0 && $this->includeMaximum));
    }

    /** Clamp to a closed range; preserves the original value or selected bound representation.
     * @throws InvalidNumberException
     */
    public function clamp(int|float|string $value): int|float|string
    {
        if (!$this->includeMinimum || !$this->includeMaximum) {
            throw new InvalidNumberException('Clamping requires a closed range.');
        }
        if ((is_int($value) && is_int($this->minimum) && is_int($this->maximum))
            || (is_float($value) && is_float($this->minimum) && is_float($this->maximum) && is_finite($value))) {
            return $value < $this->minimum ? $this->minimum : ($value > $this->maximum ? $this->maximum : $value);
        }
        $normalized = NumericValueComparator::normalize($value);
        if ($normalized === null) {
            throw new InvalidNumberException('Expected a finite decimal value.');
        }
        if (NumericValueComparator::compareNormalized($normalized, $this->lower) < 0) {
            return $this->minimum;
        }
        if (NumericValueComparator::compareNormalized($normalized, $this->upper) > 0) {
            return $this->maximum;
        }
        return $value;
    }

    /** Avoid allowing serialized internal cache data to override the invariant. */
    public function __serialize(): array
    {
        return [
            NumericEncoding::encode($this->minimum),
            NumericEncoding::encode($this->maximum),
            $this->includeMinimum,
            $this->includeMaximum,
        ];
    }

    /** @param array<array-key, mixed> $data
     * @throws InvalidNumberException
     */
    public function __unserialize(array $data): void
    {
        if (!array_is_list($data) || count($data) !== 4
            || !is_bool($data[2]) || !is_bool($data[3])) {
            throw new InvalidNumberException('Invalid serialized numeric range.');
        }
        $this->__construct(NumericEncoding::decode($data[0]), NumericEncoding::decode($data[1]), $data[2], $data[3]);
    }
}
