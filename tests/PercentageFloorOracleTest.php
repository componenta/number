<?php

declare(strict_types=1);

use function Componenta\Number\Tests\Support\percentageFloorCases;

require_once __DIR__.'/Support/PercentageFloorOracle.php';

it('matches the independent exact decimal percentage floor in every tested precision mode', function (string $group, string $precision): void {
    foreach (percentageFloorCases($group, $precision) as [$actual, $expected, $label]) {
        expect($actual)->toBe($expected, $label);
    }
})->with(['decimal', 'boundary', 'limits', 'scientific'])->with(['-1', '3', '17', '0']);
