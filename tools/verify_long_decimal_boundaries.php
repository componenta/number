<?php

declare(strict_types=1);

require __DIR__.'/bootstrap.php';
require __DIR__.'/../tests/Support/LongDecimalBoundaryOracle.php';

use function Componenta\Number\Tests\Support\longDecimalBoundaryCases;

$count = 0;
foreach (['length', 'significant', 'compensated', 'grammar', 'scaled'] as $group) {
    foreach (longDecimalBoundaryCases($group) as [$actual, $expected, $label]) {
        if ($actual !== $expected) {
            fwrite(STDERR, 'NUMBER_PARSER_MISMATCH ' . json_encode(
                [$label, $expected, $actual],
                JSON_THROW_ON_ERROR,
            ) . PHP_EOL);
            exit(1);
        }
        ++$count;
    }
}
printf("PHP %s (%d-bit): %d exact long-decimal boundary checks passed.\n", PHP_VERSION, PHP_INT_SIZE * 8, $count);
