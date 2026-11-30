<?php

declare(strict_types=1);

require __DIR__.'/bootstrap.php';
require __DIR__.'/../tests/Support/NumericPolicyOracle.php';

use function Componenta\Number\Tests\Support\numericPolicyCases;

$count = 0;
foreach (['-1', '3'] as $precision) {
    ini_set('serialize_precision', $precision);
    foreach (numericPolicyCases() as [$actual, $expected, $label]) {
        if ($actual !== $expected) {
            fwrite(STDERR, 'NUMBER_POLICY_MISMATCH ' . json_encode(
                [$label, $precision, $expected, $actual],
                JSON_THROW_ON_ERROR,
            ) . PHP_EOL);
            exit(1);
        }
        ++$count;
    }
}
printf("PHP %s (%d-bit): %d exact numerical policy checks passed.\n", PHP_VERSION, PHP_INT_SIZE * 8, $count);
