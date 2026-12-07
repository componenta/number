<?php

declare(strict_types=1);

require __DIR__.'/bootstrap.php';
require __DIR__.'/../tests/Support/PowerIntervalOracle.php';

use function Componenta\Number\Tests\Support\powerIntervalOracleCases;
use function Componenta\Number\Tests\Support\powerRangeCertificateCases;
use function Componenta\Number\Tests\Support\exactPowerOfTwoCases;
use function Componenta\Number\Tests\Support\nativeScalePowerIntervalCases;

$count = 0;
foreach (['normal', 'extreme', 'range', 'highPrecision'] as $group) {
    foreach (powerIntervalOracleCases($group) as [$actual, $expected, $label]) {
        if ($actual !== $expected) {
            throw new RuntimeException("Invalid power interval: $label");
        }
        ++$count;
    }
}
foreach (powerRangeCertificateCases() as [$actual, $expected, $label]) {
    if ($actual !== $expected) {
        throw new RuntimeException("Invalid power interval: $label");
    }
    ++$count;
}
foreach (exactPowerOfTwoCases() as [$actual, $expected, $label]) {
    if ($actual !== $expected) {
        throw new RuntimeException("Invalid power interval: $label");
    }
    ++$count;
}
foreach (nativeScalePowerIntervalCases() as [$actual, $expected, $label]) {
    if ($actual !== $expected) {
        throw new RuntimeException("Invalid power interval: $label");
    }
    ++$count;
}
printf("PHP %s (%d-bit): %d independent power interval checks passed.\n", PHP_VERSION, PHP_INT_SIZE * 8, $count);
