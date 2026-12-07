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

it('returns sound native dyadic enclosures at both integer scale limits', function (): void {
    foreach (nativeScalePowerIntervalCases() as [$actual, $expected, $label]) {
        expect($actual)->toBe($expected, $label);
    }
});

it('bounds large powers with a sound certificate or native dyadic exponents', function (int $scale, int $direction): void {
    // The square is 9 * 2^(2s), with binary order 2s+3. The exact
    // cube is 27 * 2^(3s), with binary order 3s+4 outside native range.
    $bounds = PowerInterval::calculate([1, '11', $scale], '11', 0, 8, PHP_INT_MAX - 2);

    if (is_int($bounds)) {
        expect($bounds)->toBe($direction);
        return;
    }

    expect($bounds[0][2])->toBeInt()
        ->and($bounds[1][2])->toBeInt();
})->with([
    'growing base' => [intdiv(PHP_INT_MAX - 5, 2), 1],
    'shrinking base' => [intdiv(PHP_INT_MIN, 2), -1],
]);
