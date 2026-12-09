<?php

declare(strict_types=1);

require __DIR__.'/bootstrap.php';
require __DIR__.'/../tests/Support/PercentageFloorOracle.php';

use function Componenta\Number\Tests\Support\percentageFloorCases;

$count = 0;
foreach (['decimal', 'boundary', 'limits', 'scientific', 'nativeProducts'] as $group) {
    foreach (['-1', '3', '17', '0'] as $precision) {
        foreach (percentageFloorCases($group, $precision) as [$actual, $expected, $label]) {
            if ($actual !== $expected) {
                throw new RuntimeException(json_encode([$label, $expected, $actual], JSON_THROW_ON_ERROR));
            }
            ++$count;
        }
    }
}
printf("PHP %s (%d-bit): %d exact decimal percentage floor checks passed.\n", PHP_VERSION, PHP_INT_SIZE * 8, $count);
