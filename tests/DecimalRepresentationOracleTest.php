<?php

declare(strict_types=1);

use function Componenta\Number\Tests\Support\decimalRepresentationCases;
use function Componenta\Number\Tests\Support\nativeDecimalCases;

require_once __DIR__.'/Support/DecimalRepresentationOracle.php';

it('preserves exact decimal coefficient, order and scale under equivalent spellings', function (): void {
    foreach (decimalRepresentationCases('normalize') as [$actual, $expected, $label]) {
        expect($actual)->toBe($expected, $label);
    }
});

it('classifies exact integral decimal conversions consistently at both native widths', function (): void {
    foreach (decimalRepresentationCases('parse') as [$actual, $expected, $label]) {
        expect($actual)->toBe($expected, $label);
    }
});

it('determines decimal parity without narrowing arbitrary exponents', function (): void {
    foreach (decimalRepresentationCases('parity') as [$actual, $expected, $label]) {
        expect($actual)->toBe($expected, $label);
    }
});

it('keeps decimal ordering and singleton range membership consistent across equivalent representations', function (): void {
    foreach (decimalRepresentationCases('comparison') as [$actual, $expected, $label]) {
        expect($actual)->toBe($expected, $label);
    }
});

it('preserves exact native decimal order and divisor factorization across scaled spellings', function (): void {
    foreach (nativeDecimalCases() as [$actual, $expected, $label]) {
        expect($actual)->toBe($expected, $label);
    }
});
