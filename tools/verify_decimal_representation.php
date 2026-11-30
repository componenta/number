<?php

declare(strict_types=1);

require __DIR__.'/bootstrap.php';
require __DIR__.'/../tests/Support/DecimalRepresentationOracle.php';

use function Componenta\Number\Tests\Support\decimalRepresentationCases;
use function Componenta\Number\Tests\Support\nativeDecimalCases;
use function Componenta\Number\Tests\Support\longSignificandCases;
use function Componenta\Number\Tests\Support\explicitZeroExponentCases;

$count = 0;
foreach (['normalize', 'parse', 'parity', 'comparison'] as $group) {
    foreach (decimalRepresentationCases($group) as [$actual, $expected, $label]) {
        if ($actual !== $expected) {
            throw new RuntimeException(json_encode([$label, $expected, $actual], JSON_THROW_ON_ERROR));
        }
        ++$count;
    }
}
foreach (nativeDecimalCases() as [$actual, $expected, $label]) {
    if ($actual !== $expected) {
        throw new RuntimeException(json_encode([$label, $expected, $actual], JSON_THROW_ON_ERROR));
    }
    ++$count;
}
foreach (longSignificandCases() as [$actual, $expected, $label]) {
    if ($actual !== $expected) {
        throw new RuntimeException(json_encode([$label, $expected, $actual], JSON_THROW_ON_ERROR));
    }
    ++$count;
}
foreach (explicitZeroExponentCases() as [$actual, $expected, $label]) {
    if ($actual !== $expected) {
        throw new RuntimeException(json_encode([$label, $expected, $actual], JSON_THROW_ON_ERROR));
    }
    ++$count;
}
printf("PHP %s (%d-bit): %d independent decimal representation checks passed.\n", PHP_VERSION, PHP_INT_SIZE * 8, $count);
