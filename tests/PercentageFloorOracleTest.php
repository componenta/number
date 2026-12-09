<?php

declare(strict_types=1);

use Componenta\Number\Percentage;

use function Componenta\Number\Tests\Support\percentageFloorCases;

require_once __DIR__.'/Support/PercentageFloorOracle.php';

it('matches the independent exact decimal percentage floor in every tested precision mode', function (string $group, string $precision): void {
    foreach (percentageFloorCases($group, $precision) as [$actual, $expected, $label]) {
        expect($actual)->toBe($expected, $label);
    }
})->with(['decimal', 'boundary', 'limits', 'scientific', 'nativeProducts'])->with(['-1', '3', '17', '0']);

it('floors an exact decimal boundary with low display precision', function (): void {
    $previous = ini_get('precision');

    try {
        ini_set('precision', '3');

        // 625,000 × 0.123456 is exactly 77,160.
        expect(Percentage::floorOf(625_000, 12.3456))->toBe(77_160);
    } finally {
        ini_set('precision', (string) $previous);
    }
});

it('preserves the exact floor of a scientific percentage at an integer boundary', function (): void {
    $previous = ini_get('serialize_precision');

    try {
        ini_set('serialize_precision', '3');

        // 1,677,721,600 × 2^-24 / 100 is exactly one on the binary grid.
        // Its shortest decimal percentage rounds just above that boundary.
        expect(Percentage::floorOf(1_677_721_600, 2.0 ** -24))->toBe(1);
    } finally {
        ini_set('serialize_precision', (string) $previous);
    }
});


it('validates a nonfinite or out-of-range percentage even for an empty source', function (float $rate): void {
    expect(fn () => Percentage::floorOf(0, $rate))
        ->toThrow(\Componenta\Number\Exception\InvalidNumberException::class);
})->with([[NAN], [INF], [-INF], [-0.1], [100.00000000000001]]);
