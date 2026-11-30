<?php

declare(strict_types=1);

use function Componenta\Number\Tests\Support\dyadicOracleCases;

require_once __DIR__.'/Support/DyadicOracle.php';

it('computes exact unsigned binary operations across native limb boundaries', function (): void {
    foreach (dyadicOracleCases('unsigned') as [$actual, $expected, $label]) {
        expect($actual)->toBe($expected, $label);
    }
});

it('preserves represented native values and exact dyadic arithmetic before final rounding', function (string $group): void {
    foreach (dyadicOracleCases($group) as [$actual, $expected, $label]) {
        expect($actual)->toBe($expected, $label);
    }
})->with(['decompose', 'sum', 'product', 'magnitude']);

it('rounds positive dyadic products outward on the requested precision grid', function (): void {
    foreach (dyadicOracleCases('productBound') as [$actual, $expected, $label]) {
        expect($actual)->toBe($expected, $label);
    }
});

it('bounds positive dyadic roots outward using independent integer-root expectations', function (): void {
    foreach (dyadicOracleCases('rootBound') as [$actual, $expected, $label]) {
        expect($actual)->toBe($expected, $label);
    }
});

it('rounds exact dyadic ratios and roots at independently constructed binary64 midpoints', function (string $group): void {
    foreach (dyadicOracleCases($group) as [$actual, $expected, $label]) {
        expect($actual)->toBe($expected, $label);
    }
})->with(['ratio', 'root']);
