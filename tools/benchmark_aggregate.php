<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use Componenta\Number\Exception\NumberOverflowException;
use Componenta\Number\Exception\NumberResourceLimitException;
use Componenta\Number\NumericAggregate as A;

function aggregateBenchmarkFactors(int $count, int|float $value): Generator
{
    for ($i = 0; $i < $count; ++$i) {
        yield $value;
    }
}

$cases = [
    [1000, 3, NumberOverflowException::class],
    [5000, 3, NumberOverflowException::class],
    [10000, 3, NumberOverflowException::class],
    [42000, 3, NumberOverflowException::class],
    [100000, 2, NumberOverflowException::class],
    [1261, 1.0 + 2.0 ** -52, NumberResourceLimitException::class],
];

foreach ($cases as [$count, $factor, $expected]) {
    $times = [];
    for ($repeat = 0; $repeat < 3; ++$repeat) {
        $started = hrtime(true);
        try {
            A::product(aggregateBenchmarkFactors($count, $factor));
            throw new RuntimeException('Benchmark input must exceed the specified range or budget.');
        } catch (NumberOverflowException|NumberResourceLimitException $error) {
            if (get_class($error) !== $expected) {
                throw $error;
            }
        }
        $times[] = (hrtime(true) - $started) / 1e6;
    }
    sort($times);
    printf("%d × %s: %.3f ms (median of 3)\n", $count, json_encode($factor, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION), $times[1]);
}

// An exact odd coefficient of 65,536 bits, with a finite result despite
// its length. Independently rounded from Python Fraction.
foreach ([
    [32769, 2.0 ** -15, '3ff00020000004ec'],
    [65537, 2.0 ** -16, NumberResourceLimitException::class],
] as [$tail, $scale, $expected]) {
    $times = [];
    for ($repeat = 0; $repeat < 3; ++$repeat) {
        $factors = (static function () use ($tail, $scale): Generator {
            yield from aggregateBenchmarkFactors(1260, 1.0 + 2.0 ** -52);
            yield $tail;
            yield $scale;
        })();
        $started = hrtime(true);
        try {
            $value = A::product($factors);
            $actual = is_float($value) ? bin2hex(pack('E', $value)) : 'int:' . $value;
        } catch (NumberResourceLimitException $error) {
            $actual = get_class($error);
        }
        $times[] = (hrtime(true) - $started) / 1e6;
        if ($actual !== $expected) {
            throw new RuntimeException("Unexpected compensated product result: $actual");
        }
    }
    sort($times);
    printf("Compensated default coefficient budget, tail %d: %.3f ms (median of 3)\n", $tail, $times[1]);
}
