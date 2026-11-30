<?php

declare(strict_types=1);

use function Componenta\Number\Tests\Support\precisionComparisonCases;
use function Componenta\Number\Tests\Support\precisionDecimalMidpointCases;
use function Componenta\Number\Tests\Support\precisionPowerCases;
use function Componenta\Number\Tests\Support\precisionPowerVectors;
use function Componenta\Number\Tests\Support\precisionRootEstimateCases;
use function Componenta\Number\Tests\Support\precisionRootMidpointCases;

require_once __DIR__.'/Support/PrecisionInvariants.php';

it('preserves the ordering and nullable behavior of the public decimal comparison alias', function (): void {
    foreach (precisionComparisonCases() as [$actual, $expected, $label]) {
        expect($actual)->toBe($expected, $label);
    }
});

it('rounds decimal strings correctly on both sides of exact binary64 range midpoints', function (): void {
    foreach (precisionDecimalMidpointCases() as [$actual, $expected, $label]) {
        expect($actual)->toBe($expected, $label);
    }
});

it('does not let a native root estimate change the correctly rounded exact rational root', function (): void {
    foreach (precisionRootEstimateCases() as [$actual, $expected, $label]) {
        expect($actual)->toBe($expected, $label);
    }
});

it('rounds exact rational roots on either side of a midpoint and resolves ties to even independently of estimates', function (): void {
    foreach (precisionRootMidpointCases() as [$actual, $expected, $label]) {
        expect($actual)->toBe($expected, $label);
    }
});

it('retains the represented result of sensitive powers close to one and at extreme base magnitudes', function (string $baseBits, string $exponentBits, string $expected): void {
    foreach (precisionPowerCases($baseBits, $exponentBits, $expected) as [$actual, $wanted, $label]) {
        expect($actual)->toBe($wanted, $label);
    }
})->with(precisionPowerVectors());
