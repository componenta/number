<?php

declare(strict_types=1);

require __DIR__.'/bootstrap.php';
require __DIR__.'/../tests/Support/FloatRoundingOracle.php';

use function Componenta\Number\Tests\Support\floatRoundingCases;
use function Componenta\Number\Tests\Support\extremePrecisionCases;

$count = 0;
foreach (['ties', 'boundaries', 'random'] as $group) {
    foreach (floatRoundingCases($group) as [$actual, $expected, $label]) {
        if ($actual !== $expected) {
            throw new RuntimeException(json_encode([$label, $expected, $actual], JSON_THROW_ON_ERROR));
        }
        ++$count;
    }
}
foreach (extremePrecisionCases() as [$actual, $expected, $label]) {
    if ($actual !== $expected) {
        throw new RuntimeException(json_encode([$label, $expected, $actual], JSON_THROW_ON_ERROR));
    }
    ++$count;
}
printf("PHP %s (%d-bit): %d exact float rounding oracle checks passed.\n", PHP_VERSION, PHP_INT_SIZE * 8, $count);
