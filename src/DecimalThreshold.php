<?php

declare(strict_types=1);

namespace Componenta\Number;

use Componenta\Number\Exception\InvalidNumberException;
use Componenta\Number\Internal\NumericEncoding;
use Componenta\Number\Internal\NumericValueComparator;

/** A finite decimal reference that is normalized once for repeated comparisons. */
final readonly class DecimalThreshold
{
    /** @var array{-1|0|1, string, array{-1|0|1, string}, array{-1|0|1, string}} */
    private array $normalized;

    /** @throws InvalidNumberException */
    public function __construct(private int|float|string $reference)
    {
        $this->normalized = NumericValueComparator::normalize($reference)
            ?? throw new InvalidNumberException('A decimal threshold must be a finite numeric value.');
    }

    /**
     * Compare a candidate with the reference using the decimal ordering of NumericComparator.
     *
     * @return -1|0|1|null Null for a candidate outside the finite decimal domain.
     */
    public function compare(mixed $value): ?int
    {
        if ((is_int($value) && is_int($this->reference))
            || (is_float($value) && is_float($this->reference) && is_finite($value))) {
            return $value <=> $this->reference;
        }

        $normalized = NumericValueComparator::normalize($value);
        return $normalized === null
            ? null
            : NumericValueComparator::compareNormalized($normalized, $this->normalized);
    }

    /** @return array{int|string|array{float: string}} */
    public function __serialize(): array
    {
        return [NumericEncoding::encode($this->reference)];
    }

    /** @param array<array-key, mixed> $data
     * @throws InvalidNumberException
     */
    public function __unserialize(array $data): void
    {
        if (!array_is_list($data) || count($data) !== 1) {
            throw new InvalidNumberException('Invalid serialized decimal threshold.');
        }
        $this->__construct(NumericEncoding::decode($data[0]));
    }
}
