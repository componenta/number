<?php

declare(strict_types=1);

require __DIR__.'/bootstrap.php';
require __DIR__.'/../tests/Support/IntervalOracle.php';

use function Componenta\Number\Tests\Support\rangeOracleCases;
use function Componenta\Number\Tests\Support\sequenceOracleCases;

$count = 0;
foreach (['float', 'int'] as $kind) {
    foreach (['finite', 'exception', 'prefix'] as $group) {
        foreach (sequenceOracleCases($kind, $group) as [$actual, $expected, $label]) {
            if ($actual !== $expected) {
                throw new RuntimeException(json_encode([$label, $expected, $actual], JSON_THROW_ON_ERROR));
            }
            ++$count;
        }
    }
}
foreach (range(0, 4) as $group) {
    foreach (rangeOracleCases($group) as [$actual, $expected, $label]) {
        if ($actual !== $expected) {
            throw new RuntimeException(json_encode([$label, $expected, $actual], JSON_THROW_ON_ERROR));
        }
        ++$count;
    }
}
printf("PHP %s (%d-bit): %d independent interval and progression oracle checks passed.\n", PHP_VERSION, PHP_INT_SIZE * 8, $count);
