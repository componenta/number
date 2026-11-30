<?php

declare(strict_types=1);

use function Componenta\Number\Tests\Support\powerIntervalOracleCases;

require_once __DIR__.'/Support/PowerIntervalOracle.php';

it('encloses exact rational powers with a proven outward error budget', function (): void {
    foreach (powerIntervalOracleCases('normal') as [$actual, $expected, $label]) {
        expect($actual)->toBe($expected, $label);
    }
});

it('certifies huge exponent ranges without narrowing exponent bits or materializing their powers', function (): void {
    foreach (powerIntervalOracleCases('extreme') as [$actual, $expected, $label]) {
        expect($actual)->toBe($expected, $label);
    }
});
