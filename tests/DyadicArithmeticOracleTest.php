<?php

declare(strict_types=1);

use function Componenta\Number\Tests\Support\dyadicOracleCases;
use function Componenta\Number\Tests\Support\binaryProductCases;

require_once __DIR__.'/Support/DyadicOracle.php';

it('computes exact unsigned binary operations across native limb boundaries', function (): void {
    foreach (dyadicOracleCases('unsigned') as [$actual, $expected, $label]) {
        expect($actual)->toBe($expected, $label);
    }
})->group('numeric-kernel');

it('preserves represented native values and exact dyadic arithmetic before final rounding', function (string $group): void {
    foreach (dyadicOracleCases($group) as [$actual, $expected, $label]) {
        expect($actual)->toBe($expected, $label);
    }
})->group('numeric-kernel')->with(['decompose', 'sum', 'product', 'magnitude']);

it('rounds positive dyadic products outward on the requested precision grid', function (): void {
    foreach (dyadicOracleCases('productBound') as [$actual, $expected, $label]) {
        expect($actual)->toBe($expected, $label);
    }
})->group('numeric-kernel');

it('bounds positive dyadic roots outward using independent integer-root expectations', function (): void {
    foreach (dyadicOracleCases('rootBound') as [$actual, $expected, $label]) {
        expect($actual)->toBe($expected, $label);
    }
})->group('numeric-kernel');

it('rounds exact dyadic ratios and roots at independently constructed binary64 midpoints', function (string $group): void {
    foreach (dyadicOracleCases($group) as [$actual, $expected, $label]) {
        expect($actual)->toBe($expected, $label);
    }
})->group('numeric-kernel')->with(['ratio', 'root']);

it('computes exact unsigned binary quotient and remainder before any float rounding', function (): void {
    foreach (dyadicOracleCases('division') as [$actual, $expected, $label]) {
        expect($actual)->toBe($expected, $label);
    }
    expect(fn () => \Componenta\Number\Internal\UnsignedBinary::divide('101', '0'))
        ->toThrow(\LogicException::class);
})->group('numeric-kernel');

it('propagates binary carries and borrows exactly across both native integer widths', function (): void {
    foreach (dyadicOracleCases('linear') as [$actual, $expected, $label]) {
        expect($actual)->toBe($expected, $label);
    }
})->group('numeric-kernel');

it('multiplies binary coefficients across signed native limits and full-limb carry chains', function (): void {
    foreach (binaryProductCases() as [$actual, $expected, $label]) {
        expect($actual)->toBe($expected, $label);
    }
})->group('numeric-kernel');
