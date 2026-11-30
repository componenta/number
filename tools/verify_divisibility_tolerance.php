<?php

declare(strict_types=1);

require __DIR__.'/bootstrap.php';
require __DIR__.'/../tests/Support/DivisibilityToleranceOracle.php';

use function Componenta\Number\Tests\Support\divisibilityToleranceCases;

$count = 0;
foreach (['-1', '3'] as $precision) {
    foreach (divisibilityToleranceCases($precision) as [$actual, $expected, $label]) {
        if ($actual !== $expected) {
            throw new RuntimeException(json_encode([$label, $precision, $expected, $actual], JSON_THROW_ON_ERROR));
        }
        ++$count;
    }
}
printf("PHP %s (%d-bit): %d independent divisibility tolerance checks passed.\n", PHP_VERSION, PHP_INT_SIZE * 8, $count);
