<?php

declare(strict_types=1);

use function Componenta\Number\Tests\Support\powerIntervalOracleCases;
use function Componenta\Number\Tests\Support\powerRangeCertificateCases;
use function Componenta\Number\Tests\Support\exactPowerOfTwoCases;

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

it('never certifies a binary range cutoff on the wrong side of an exact power', function (): void {
    foreach (powerRangeCertificateCases() as [$actual, $expected, $label]) {
        expect($actual)->toBe($expected, $label);
    }
});

it('encloses exact powers of two without narrowing large orders or losing fractional roots', function (): void {
    foreach (exactPowerOfTwoCases() as [$actual, $expected, $label]) {
        expect($actual)->toBe($expected, $label);
    }
});

it('checks non-binary range certificates and high-precision enclosures against exact integer roots', function (string $group): void {
    foreach (powerIntervalOracleCases($group) as [$actual, $expected, $label]) {
        expect($actual)->toBe($expected, $label);
    }
})->with(['range', 'highPrecision']);
