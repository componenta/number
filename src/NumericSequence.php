<?php

declare(strict_types=1);

namespace Componenta\Number;

use Componenta\Number\Exception\InvalidNumberException;
use Componenta\Number\Internal\NumericEncoding;
use Componenta\Number\Internal\Binary64Arithmetic;
use Componenta\Number\Exception\NumberDomainException;
use Componenta\Number\Exception\NumberOverflowException;
use Componenta\Number\Exception\NumberResourceLimitException;

/**
 * Lazy finite arithmetic progression with inclusive endpoint if reached.
 * Each iterator owns its traversal state. Float mode rounds each term
 * of the exact represented progression independently.
 * @implements \IteratorAggregate<int, int|float>
 */
final readonly class NumericSequence implements \IteratorAggregate
{
    private function __construct(
        public int|float $start,
        public int|float $end,
        public int|float $step,
    ) {
        if (!is_finite((float) $start) || !is_finite((float) $end) || !is_finite((float) $step)
            || $step == 0 || ($start < $end && $step < 0) || ($start > $end && $step > 0)) {
            throw new InvalidNumberException('Expected finite bounds and a non-zero step directed towards the end.');
        }
    }

    /** @throws InvalidNumberException */
    public static function integers(int $start, int $end, int $step = 1): self
    {
        return new self($start, $end, $step);
    }

    /** @throws InvalidNumberException */
    public static function floats(float $start, float $end, float $step = 1.0): self
    {
        return new self($start, $end, $step);
    }

    /**
     * Bounded ascending native progression, with exact integer preference
     * for mixed integral operands. The bound is checked before the first
     * value is yielded and independently enforced during iteration.
     *
     * @return \Generator<int, int|float>
     * @throws InvalidNumberException|NumberDomainException|NumberResourceLimitException
     */
    public static function boundedAscending(int|float $start, int|float $end, int|float $step, int $maxElements): \Generator
    {
        if (!is_finite($start) || !is_finite($end) || !is_finite($step)
            || NumericComparator::compareNative($start, $end) > 0 || $step <= 0 || $maxElements < 1) {
            throw new InvalidNumberException('Expected an ascending finite range, a positive step and a positive limit.');
        }

        if (is_int($start) || is_int($end) || is_int($step)) {
            $integerStart = NumberParser::tryParseInt($start);
            $integerEnd = NumberParser::tryParseInt($end);
            $integerStep = NumberParser::tryParseInt($step);
            if ($integerStart !== null && $integerEnd !== null && $integerStep !== null) {
                $start = $integerStart;
                $end = $integerEnd;
                $step = $integerStep;
            }
        }

        if (Binary64Arithmetic::sequenceExceedsLimit($start, $end, $step, $maxElements)) {
            throw new NumberResourceLimitException('Range exceeds the maximum number of elements.');
        }

        $count = 0;
        foreach (self::iterate($start, $end, $step) as $value) {
            if ($count === $maxElements) {
                throw new NumberResourceLimitException('Range exceeds the maximum number of elements.');
            }
            ++$count;
            yield $value;
        }
    }

    /** @return \Generator<int, int|float>
     * @throws NumberDomainException If a floating-point step ceases to advance before the endpoint. */
    public function getIterator(): \Generator
    {
        yield from self::iterate($this->start, $this->end, $this->step);
    }

    /** @return \Generator<int, int|float> */
    private static function iterate(int|float $start, int|float $end, int|float $step): \Generator
    {
        if (!is_int($start) || !is_int($end) || !is_int($step)) {
            yield from Binary64Arithmetic::floatingSequence($start, $end, $step);
            return;
        }

        $value = $start;
        $ascending = $step > 0;
        while ($ascending ? $value <= $end : $value >= $end) {
            yield $value;
            if ($value === $end) {
                return;
            }
            try {
                $value = IntegerMath::add($value, $step);
            } catch (NumberOverflowException) {
                // An overflowing step has crossed the finite native endpoint.
                return;
            }
        }
    }

    public function __serialize(): array
    {
        return [
            NumericEncoding::encode($this->start),
            NumericEncoding::encode($this->end),
            NumericEncoding::encode($this->step),
        ];
    }

    /** @param array<array-key, mixed> $data
     * @throws InvalidNumberException
     */
    public function __unserialize(array $data): void
    {
        if (!array_is_list($data) || count($data) !== 3) {
            throw new InvalidNumberException('Invalid serialized numeric sequence.');
        }
        $start = NumericEncoding::decode($data[0]);
        $end = NumericEncoding::decode($data[1]);
        $step = NumericEncoding::decode($data[2]);
        if (!(is_int($start) && is_int($end) && is_int($step))
            && !(is_float($start) && is_float($end) && is_float($step))) {
            throw new InvalidNumberException('Invalid serialized numeric sequence.');
        }
        $this->__construct($start, $end, $step);
    }
}
