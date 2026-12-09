<?php

declare(strict_types=1);

use function Componenta\Number\Tests\Support\unsignedDecimalCases;

require_once __DIR__.'/Support/UnsignedDecimalOracle.php';

it('performs exact unsigned decimal arithmetic across carry and borrow boundaries', function (): void {
    foreach (unsignedDecimalCases('arithmetic') as [$actual, $expected, $label]) {
        expect($actual)->toBe($expected, $label);
    }
})->group('numeric-kernel');

it('extracts exactly the requested number of factors and preserves the remaining coefficient', function (): void {
    foreach (unsignedDecimalCases('factors') as [$actual, $expected, $label]) {
        expect($actual)->toBe($expected, $label);
    }
})->group('numeric-kernel');

it('decides exact integer divisibility across both native limb widths and near quotient-estimation boundaries', function (): void {
    foreach (unsignedDecimalCases('division') as [$actual, $expected, $label]) {
        expect($actual)->toBe($expected, $label);
    }
})->group('numeric-kernel');

it('multiplies complete decimal coefficients exactly across both limb widths', function (): void {
    foreach (unsignedDecimalCases('products') as [$actual, $expected, $label]) {
        expect($actual)->toBe($expected, $label);
    }
})->group('numeric-kernel');

it('preserves exact divisibility after correcting an overestimated quotient digit and long carry chains', function (): void {
    foreach (unsignedDecimalCases('correction') as [$actual, $expected, $label]) {
        expect($actual)->toBe($expected, $label);
    }
})->group('numeric-kernel');
