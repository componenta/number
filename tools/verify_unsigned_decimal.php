<?php

declare(strict_types=1);

require __DIR__.'/bootstrap.php';
require __DIR__.'/../tests/Support/UnsignedDecimalOracle.php';

use function Componenta\Number\Tests\Support\unsignedDecimalCases;

$count = 0;
foreach (['arithmetic', 'factors', 'division', 'products', 'correction'] as $group) {
    foreach (unsignedDecimalCases($group) as [$actual, $expected, $label]) {
        if ($actual !== $expected) {
            throw new RuntimeException(json_encode([$label, $expected, $actual], JSON_THROW_ON_ERROR));
        }
        ++$count;
    }
}
printf("PHP %s (%d-bit): %d independent decimal integer kernel checks passed.\n", PHP_VERSION, PHP_INT_SIZE * 8, $count);
