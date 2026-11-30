<?php

declare(strict_types=1);

namespace Componenta\Number\Tests\Support;

use Componenta\Number\Exception\InvalidNumberException;
use Componenta\Number\Exception\NumberDomainException;
use Componenta\Number\NumericRange;
use Componenta\Number\NumericSequence;

function intervalOracleFixture(): array
{
    static $fixture;
    return $fixture ??= json_decode(
        file_get_contents(__DIR__.'/../Fixtures/interval-oracle.json'),
        true,
        flags: JSON_THROW_ON_ERROR,
    );
}

function intervalFloat(string $bits): float
{
    return unpack('Evalue', hex2bin($bits))['value'];
}

/** Preserve native type and signed zero when comparing a selected scalar. */
function intervalScalar(mixed $value): array
{
    return match (true) {
        is_float($value) => ['float', bin2hex(pack('E', $value))],
        is_int($value) => ['int', (string) $value],
        is_string($value) => ['string', $value],
        default => throw new \RuntimeException('Expected a numeric scalar.'),
    };
}

/** @return array{list<array{int, array}>, string} */
function observeIntervalSequence(NumericSequence $sequence, int $count, bool $prefix): array
{
    $result = [];
    // A mutant that fails to terminate must not hang the entire test.
    // A deliberately bounded prefix does not request the next term.
    try {
        foreach ($sequence as $key => $value) {
            $result[] = [$key, intervalScalar($value)];
            if ($prefix && count($result) === $count) {
                return [$result, 'prefix'];
            }
            if (count($result) > $count) {
                return [$result, 'too_many'];
            }
        }
    } catch (NumberDomainException) {
        return [$result, 'stagnation'];
    }
    return [$result, 'end'];
}

/** @return \Generator<int, array{mixed, mixed, string}> */
function sequenceOracleCases(string $kind, string $group): \Generator
{
    $fixture = intervalOracleFixture();
    $rows = $kind === 'float' ? $fixture['float'] : $fixture['integer'][PHP_INT_SIZE * 8];
    foreach ($rows as $i => [$start, $end, $step, $expected, $status, $description]) {
        if (($status === 'prefix' ? 'prefix' : ($status === 'invalid' || $status === 'stagnation' ? 'exception' : 'finite')) !== $group) {
            continue;
        }
        $label = "$kind/$group/$i/$description";
        $arguments = $kind === 'float'
            ? [intervalFloat($start), intervalFloat($end), intervalFloat($step)]
            : [(int) $start, (int) $end, (int) $step];

        try {
            $sequence = $kind === 'float'
                ? NumericSequence::floats(...$arguments)
                : NumericSequence::integers(...$arguments);
        } catch (InvalidNumberException) {
            yield ['invalid', $status, "$label constructor rejection"];
            continue;
        }

        if ($status === 'invalid') {
            yield ['accepted', 'invalid', "$label constructor acceptance"];
            continue;
        }

        $wanted = [];
        foreach ($expected as $index => $term) {
            $wanted[] = [$index, [$kind, $term]];
        }
        $prefix = $status === 'prefix';
        yield [observeIntervalSequence($sequence, count($wanted), $prefix), [$wanted, $status], $label];
        if ($prefix || $i % 19 === 0) {
            yield [observeIntervalSequence($sequence, count($wanted), $prefix), [$wanted, $status], "$label repeat"];
            $previous = ini_get('serialize_precision');
            try {
                ini_set('serialize_precision', '3');
                $copy = unserialize(serialize($sequence));
                yield [observeIntervalSequence($copy, count($wanted), $prefix), [$wanted, $status], "$label serialized"];
            } finally {
                ini_set('serialize_precision', (string) $previous);
            }
        }
    }
}

function decodeRangeScalar(array $entry): int|float|string
{
    return match ($entry[0]) {
        'int' => (int) $entry[1],
        'float' => intervalFloat($entry[1]),
        'string' => $entry[1],
        default => throw new \LogicException('Unknown range scalar type.'),
    };
}

/** @return \Generator<int, array{mixed, mixed, string}> */
function rangeOracleCases(int $group): \Generator
{
    $rows = intervalOracleFixture()['ranges'][$group];
    $count = count($rows);
    $last = $count - 1;
    foreach ($rows as $i => $lower) {
        // Check equal values with different representations, nearby
        // boundaries and wide intervals without cubic test growth.
        $upperIndices = array_unique([$i, ($i + 1) % $count, ($i + intdiv($count, 2)) % $count, 0, $last]);
        foreach ($upperIndices as $j) {
            $upper = $rows[$j];
            foreach ([true, false] as $includeMinimum) {
                foreach ([true, false] as $includeMaximum) {
                    $label = "range/$group/$i/$j/" . (int) $includeMinimum . '/' . (int) $includeMaximum;
                    $valid = $lower[2] < $upper[2]
                        || ($lower[2] === $upper[2] && $includeMinimum && $includeMaximum);
                    try {
                        $range = new NumericRange(decodeRangeScalar($lower), decodeRangeScalar($upper), $includeMinimum, $includeMaximum);
                    } catch (InvalidNumberException) {
                        yield [false, $valid, "$label rejected bounds"];
                        continue;
                    }
                    yield [true, $valid, "$label accepted bounds"];
                    if (!$valid) {
                        continue;
                    }
                    $candidates = array_unique([0, $last, $i, $j, max(0, $i - 1), min($last, $j + 1),
                        intdiv($i + $j, 2), min($last, $i + 1), max(0, $j - 1)]);
                    foreach ($candidates as $k) {
                        $candidate = $rows[$k];
                        $input = decodeRangeScalar($candidate);
                        $rank = $candidate[2];
                        $contains = ($rank > $lower[2] || ($rank === $lower[2] && $includeMinimum))
                            && ($rank < $upper[2] || ($rank === $upper[2] && $includeMaximum));
                        yield [$range->contains($input), $contains, "$label/$k membership"];
                        if ($includeMinimum && $includeMaximum) {
                            $selected = $rank < $lower[2] ? $lower : ($rank > $upper[2] ? $upper : $candidate);
                            yield [intervalScalar($range->clamp($input)), array_slice($selected, 0, 2), "$label/$k clamp"];
                        }
                    }
                    if (!$includeMinimum || !$includeMaximum) {
                        try {
                            $range->clamp(decodeRangeScalar($lower));
                            $rejected = false;
                        } catch (InvalidNumberException) {
                            $rejected = true;
                        }
                        yield [$rejected, true, "$label open clamp"];
                    }
                }
            }
        }
    }
}
