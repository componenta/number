<?php

declare(strict_types=1);

require __DIR__.'/bootstrap.php';
require __DIR__.'/../tests/Support/DivisibilityToleranceOracle.php';

use function Componenta\Number\Tests\Support\roundedDivisibilityVectors;
use function Componenta\Number\Tests\Support\roundedDivisibilityCases;

$count = 0;
foreach (['-1', '3'] as $precision) {
    ini_set('serialize_precision', $precision);
    foreach (roundedDivisibilityVectors() as $name => $vector) {
        foreach (roundedDivisibilityCases(...$vector) as [$actual, $expected, $label]) {
            if ($actual !== $expected) {
                throw new RuntimeException(json_encode([$name, $label, $precision, $expected, $actual], JSON_THROW_ON_ERROR));
            }
            ++$count;
        }
    }
}
printf("PHP %s (%d-bit): %d rounded and strict divisibility policy checks passed.\n", PHP_VERSION, PHP_INT_SIZE * 8, $count);
