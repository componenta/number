<?php

declare(strict_types=1);

use Componenta\Number\Percentage;

use function Componenta\Number\Tests\Support\percentageFloorCases;

require_once __DIR__.'/Support/PercentageFloorOracle.php';

it('matches the independent exact decimal percentage floor in every tested precision mode', function (string $group, string $precision): void {
    foreach (percentageFloorCases($group, $precision) as [$actual, $expected, $label]) {
        expect($actual)->toBe($expected, $label);
    }
})->with(['decimal', 'boundary', 'limits', 'scientific'])->with(['-1', '3', '17', '0']);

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
