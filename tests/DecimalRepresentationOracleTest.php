<?php

declare(strict_types=1);

use function Componenta\Number\Tests\Support\decimalRepresentationCases;
use function Componenta\Number\Tests\Support\nativeDecimalCases;
use function Componenta\Number\Tests\Support\longSignificandCases;
use function Componenta\Number\Tests\Support\explicitZeroExponentCases;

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

it('orders long equal-order decimal coefficients without losing trailing-digit or range semantics', function (): void {
    foreach (longSignificandCases() as [$actual, $expected, $label]) {
        expect($actual)->toBe($expected, $label);
    }
});

it('treats omitted and explicitly signed zero exponents identically in all numeric contracts', function (): void {
    foreach (explicitZeroExponentCases() as [$actual, $expected, $label]) {
        expect($actual)->toBe($expected, $label);
    }
});
