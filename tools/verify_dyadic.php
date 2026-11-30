<?php

declare(strict_types=1);

require __DIR__.'/bootstrap.php';
require __DIR__.'/../tests/Support/DyadicOracle.php';

use function Componenta\Number\Tests\Support\dyadicOracleCases;
use function Componenta\Number\Tests\Support\binaryProductCases;

$count = 0;
foreach (['unsigned', 'decompose', 'sum', 'product', 'magnitude', 'productBound', 'rootBound', 'ratio', 'root', 'division', 'linear'] as $group) {
    foreach (dyadicOracleCases($group) as [$actual, $expected, $label]) {
        if ($actual !== $expected) {
            throw new RuntimeException(json_encode([$label, $expected, $actual], JSON_THROW_ON_ERROR));
        }
        ++$count;
    }
}
foreach (binaryProductCases() as [$actual, $expected, $label]) {
    if ($actual !== $expected) {
        throw new RuntimeException(json_encode([$label, $expected, $actual], JSON_THROW_ON_ERROR));
    }
    ++$count;
}
printf("PHP %s (%d-bit): %d independent exact dyadic kernel checks passed.\n", PHP_VERSION, PHP_INT_SIZE * 8, $count);
