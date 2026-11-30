<?php

declare(strict_types=1);

require __DIR__.'/bootstrap.php';
require __DIR__.'/../tests/Support/NativePowerOracle.php';

use function Componenta\Number\Tests\Support\nativePowerOracleCases;

$count = 0;
foreach (['ordinary', 'range', 'huge', 'fractional'] as $group) {
    foreach (nativePowerOracleCases($group) as [$actual, $expected, $label]) {
        if ($actual !== $expected) {
            throw new RuntimeException(json_encode([$label, $expected, $actual], JSON_THROW_ON_ERROR));
        }
        ++$count;
    }
}
printf("PHP %s (%d-bit): %d exact native power contract checks passed.\n", PHP_VERSION, PHP_INT_SIZE * 8, $count);
