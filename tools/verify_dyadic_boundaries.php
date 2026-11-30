<?php

declare(strict_types=1);

require __DIR__.'/bootstrap.php';
require __DIR__.'/../tests/Support/DyadicBoundaryOracle.php';

use function Componenta\Number\Tests\Support\dyadicBoundaryCases;
use function Componenta\Number\Tests\Support\dyadicZeroCases;

$count = 0;
foreach (['zero', 'ratio', 'rootBound', 'root', 'rootEstimate', 'rootSeed'] as $group) {
    $cases = $group === 'zero' ? dyadicZeroCases() : dyadicBoundaryCases($group);
    foreach ($cases as [$actual, $expected, $label]) {
        if ($actual !== $expected) {
            throw new RuntimeException(json_encode([$label, $expected, $actual], JSON_THROW_ON_ERROR));
        }
        ++$count;
    }
}
printf("PHP %s (%d-bit): %d exact dyadic boundary checks passed.\n", PHP_VERSION, PHP_INT_SIZE * 8, $count);
