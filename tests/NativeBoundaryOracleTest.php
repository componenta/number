<?php

declare(strict_types=1);

use Componenta\Number\Percentage;

use function Componenta\Number\Tests\Support\nativeBoundaryOracle;
use function Componenta\Number\Tests\Support\nativeComparisonCases;

require_once __DIR__.'/Support/NativeComparisonOracle.php';

it('orders adjacent native integer and binary64 values using independent exact rational expectations', function (): void {
    foreach (nativeComparisonCases() as [$actual, $expected, $label]) {
        expect($actual)->toBe($expected, $label);
    }
});

it('floors canonical decimal percentages exactly when ordinary binary64 arithmetic crosses an integer boundary', function (): void {
    $previous = ini_get('serialize_precision');
    try {
        foreach (['-1', '3'] as $precision) {
            ini_set('serialize_precision', $precision);
            foreach (nativeBoundaryOracle()['percentage'] as [$count, $rate, $expected]) {
                expect(Percentage::floorOf((int) $count, (float) $rate))->toBe((int) $expected, "$count * $rate / 100");
            }
        }
    } finally {
        ini_set('serialize_precision', (string) $previous);
    }
});
