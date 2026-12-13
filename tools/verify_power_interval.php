<?php

declare(strict_types=1);

require __DIR__.'/bootstrap.php';
require __DIR__.'/../tests/Support/PowerIntervalOracle.php';

use function Componenta\Number\Tests\Support\powerIntervalContractCases;

$count = 0;
foreach (powerIntervalContractCases() as [$actual, $expected, $label]) {
    if ($actual !== $expected) {
        throw new RuntimeException("Invalid power interval: $label");
    }
    ++$count;
}
printf("PHP %s (%d-bit): %d independent power interval checks passed.\n", PHP_VERSION, PHP_INT_SIZE * 8, $count);
