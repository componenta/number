<?php

declare(strict_types=1);

require __DIR__.'/bootstrap.php';
require __DIR__.'/../tests/Support/PrecisionInvariants.php';

use function Componenta\Number\Tests\Support\precisionInvariantCases;

$count = 0;
foreach (precisionInvariantCases() as [$actual, $expected, $label]) {
    if ($actual !== $expected) {
        throw new RuntimeException(json_encode([$label, $expected, $actual], JSON_THROW_ON_ERROR));
    }
    ++$count;
}
printf("PHP %s (%d-bit): %d exact precision invariant checks passed.\n", PHP_VERSION, PHP_INT_SIZE * 8, $count);
