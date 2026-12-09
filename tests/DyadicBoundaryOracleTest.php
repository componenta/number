<?php

declare(strict_types=1);

use Componenta\Number\Internal\DyadicArithmetic as Dyadic;
use function Componenta\Number\Tests\Support\dyadicBoundaryCases;
use function Componenta\Number\Tests\Support\dyadicZeroCases;

require_once __DIR__.'/Support/DyadicBoundaryOracle.php';

it('preserves the exact additive and multiplicative identities of zero', function (): void {
    foreach (dyadicZeroCases() as [$actual, $expected, $label]) {
        expect($actual)->toBe($expected, $label);
    }
})->group('numeric-kernel');

it('rounds rational values at native-width, directed-root and binary64 midpoint boundaries', function (string $group): void {
    foreach (dyadicBoundaryCases($group) as [$actual, $expected, $label]) {
        expect($actual)->toBe($expected, $label);
    }
})->group('numeric-kernel')->with(['ratio', 'rootBound', 'root', 'rootEstimate', 'rootSeed']);

it('preserves the overflow sign when rounding an exact dyadic product', function (): void {
    $scale = Dyadic::decompose(2);
    $positive = Dyadic::product(Dyadic::decompose(PHP_FLOAT_MAX), $scale);
    $negative = Dyadic::product(Dyadic::decompose(-PHP_FLOAT_MAX), $scale);

    expect(Dyadic::quotient($positive, Dyadic::ONE))->toBe(INF)
        ->and(Dyadic::quotient($negative, Dyadic::ONE))->toBe(-INF);
})->group('numeric-kernel');
