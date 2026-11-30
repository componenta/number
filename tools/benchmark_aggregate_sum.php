<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use Componenta\Number\NumericAggregate as A;

/** @return Generator<int, int|float> */
function aggregateSumBenchmarkValues(string $kind, int $count): Generator
{
    if ($kind === 'float-zero') {
        yield 0.0;
    } elseif ($kind === 'exact-cancellation') {
        yield 0.125;
        yield -0.125;
    } elseif ($kind === 'overflow-cancellation') {
        yield PHP_INT_MAX;
        yield 1;
        yield -PHP_INT_MAX;
        yield -1;
    }
    for ($i = 0; $i < $count; ++$i) {
        yield match ($kind) {
            'integral-float' => 3.0,
            'fractional-float' => 0.125,
            default => 3,
        };
    }
}

// Expected means are independently rounded exact rational values.
$cases = [
    'integers' => ['int:300000', '4008000000000000'],
    'float-zero' => ['41124f8000000000', '4007fff045822823'],
    'integral-float' => ['41124f8000000000', '4008000000000000'],
    'exact-cancellation' => ['41124f8000000000', '4007ffe08b18edc5'],
    'overflow-cancellation' => ['int:300000', '4007ffc1168450e5'],
    'fractional-float' => ['40c86a0000000000', '3fc0000000000000'],
];

foreach ($cases as $kind => [$sum, $average]) {
    foreach (['sum' => $sum, 'average' => $average] as $method => $expected) {
        $times = [];
        for ($repeat = 0; $repeat < 3; ++$repeat) {
            $started = hrtime(true);
            $result = A::$method(aggregateSumBenchmarkValues($kind, 100000));
            $times[] = (hrtime(true) - $started) / 1e6;
            $actual = is_int($result) ? 'int:' . $result : bin2hex(pack('E', $result));
            if ($actual !== $expected) {
                throw new RuntimeException("$kind/$method: expected $expected, got $actual");
            }
        }
        sort($times);
        printf("%s %s: %.3f ms (median of 3)\n", $kind, $method, $times[1]);
    }
}
