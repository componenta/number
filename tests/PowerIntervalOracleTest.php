<?php

declare(strict_types=1);

use Componenta\Number\Internal\PowerInterval;

use function Componenta\Number\Tests\Support\powerIntervalOracleCases;
use function Componenta\Number\Tests\Support\powerRangeCertificateCases;
use function Componenta\Number\Tests\Support\exactPowerOfTwoCases;
use function Componenta\Number\Tests\Support\nativeScalePowerIntervalCases;

require_once __DIR__.'/Support/PowerIntervalOracle.php';

it('encloses exact rational powers with a proven outward error budget', function (): void {
    foreach (powerIntervalOracleCases('normal') as [$actual, $expected, $label]) {
        expect($actual)->toBe($expected, $label);
    }
})->group('numeric-kernel');

it('certifies huge exponent ranges without narrowing exponent bits or materializing their powers', function (): void {
    foreach (powerIntervalOracleCases('extreme') as [$actual, $expected, $label]) {
        expect($actual)->toBe($expected, $label);
    }
})->group('numeric-kernel');

it('never certifies a binary range cutoff on the wrong side of an exact power', function (): void {
    foreach (powerRangeCertificateCases() as [$actual, $expected, $label]) {
        expect($actual)->toBe($expected, $label);
    }
})->group('numeric-kernel');

it('encloses exact powers of two without narrowing large orders or losing fractional roots', function (): void {
    foreach (exactPowerOfTwoCases() as [$actual, $expected, $label]) {
        expect($actual)->toBe($expected, $label);
    }
})->group('numeric-kernel');

it('checks non-binary range certificates and high-precision enclosures against exact integer roots', function (string $group): void {
    foreach (powerIntervalOracleCases($group) as [$actual, $expected, $label]) {
        expect($actual)->toBe($expected, $label);
    }
})->group('numeric-kernel')->with(['range', 'highPrecision']);

it('returns sound native dyadic enclosures at both integer scale limits', function (): void {
    foreach (nativeScalePowerIntervalCases() as [$actual, $expected, $label]) {
        expect($actual)->toBe($expected, $label);
    }
})->group('numeric-kernel');

it('bounds large powers with a sound certificate or native dyadic exponents', function (int $scale, int $direction): void {
    // The exact cube is 27 * 2^(3s), outside every positive native
    // dyadic enclosure with at most eight significant bits. Only a
    // certificate in the mathematically correct direction can be sound.
    expect(PowerInterval::calculate([1, '11', $scale], '11', 0, 8, PHP_INT_MAX - 2))
        ->toBe($direction);
})->group('numeric-kernel')->with([
    'growing base' => [intdiv(PHP_INT_MAX - 5, 2), 1],
    'shrinking base' => [intdiv(PHP_INT_MIN, 2), -1],
]);
