<?php

declare(strict_types=1);

use Componenta\Number\Internal\DyadicArithmetic;
use function Componenta\Number\Tests\Support\integerRepresentabilityCases;
use function Componenta\Number\Tests\Support\negativePowerDomainCases;
use function Componenta\Number\Tests\Support\distanceKernelCases;
use function Componenta\Number\Tests\Support\quotientToleranceKernelCases;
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

it('estimates subnormal roots within four steps of their exact binary64 coefficient', function (
    array $numerator,
    array $denominator,
    int $degree,
    int $exponent,
    float $exactCoefficient,
): void {
    // An accurate estimate keeps the subsequent exact midpoint search local.
    $method = new ReflectionMethod(DyadicArithmetic::class, 'estimateRootCoefficient');
    $estimate = $method->invoke(null, $numerator, $denominator, $degree, $exponent, -1074);

    expect(is_finite($estimate))->toBeTrue()
        ->and(abs($estimate - $exactCoefficient))->toBeLessThanOrEqual(4.0);
})->with([
    'cube root with a non-unit divisor' => [
        [1, '100100110111101100010010010001110001010010001011101111100010001011100110111110100111100000010101110100000101001101000000100000011000000', -3233],
        [1, '110110000100101', -11],
        3,
        -1035,
        967_757_956_700.0,
    ],
    'square root with a dyadic divisor' => [
        [1, '11000011001111001101110001010100011101001', -2165],
        [1, '1', -17],
        2,
        -1054,
        1_295_021.0,
    ],
]);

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

it('detects native integers whose low bits cannot be retained in binary64', function (): void {
    foreach (integerRepresentabilityCases() as [$actual, $expected, $label]) {
        expect($actual)->toBe($expected, $label);
    }
});

it('decides exact quotient tolerance with inclusive mathematical boundaries at every tested scale', function (): void {
    foreach (quotientToleranceKernelCases() as [$actual, $expected, $label]) {
        expect($actual)->toBe($expected, $label);
    }
});

it('rejects fractional powers of every tested negative finite base', function (): void {
    foreach (negativePowerDomainCases() as [$actual, $expected, $label]) {
        expect($actual)->toBe($expected, $label);
    }
});

it('computes exact Euclidean distances even with zero coordinate differences and inaccurate estimates', function (): void {
    foreach (distanceKernelCases() as [$actual, $expected, $label]) {
        expect($actual)->toBe($expected, $label);
    }
});
