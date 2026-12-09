<?php

declare(strict_types=1);

use Componenta\Number\Divisor;

use function Componenta\Number\Tests\Support\guardedArithmeticCall;
use function Componenta\Number\Tests\Support\roundedDivisibilityVectors;
use function Componenta\Number\Tests\Support\roundedDivisibilityCases;

require_once __DIR__.'/Support/ArithmeticCompletion.php';
require_once __DIR__.'/Support/DivisibilityToleranceOracle.php';

it('does not mistake a rounded integral quotient or reconstructed product for bounded divisibility', function (): void {
    guardedArithmeticCall(static function (): void {
        // These binary64 values have an exact quotient with a nonzero fractional
        // part of at least 1/7, although native division can round to an integer.
        foreach ([
            [3.0,13510798882111490.0],
            [3.0,27021597764222972.0],
            [7.0,31525197391593476.0],
            [7.0,63050394783186920.0],
            [7.0,63050394783186936.0],
        ] as [$divisor,$value]) {
            foreach ([1.0,-1.0] as $sign) {
                $check = new Divisor($divisor*$sign);
                expect($check->matches($value))->toBeFalse()
                    ->and($check->matchesApproximately($value))->toBeFalse()
                    ->and($check->matchesApproximately(-$value))->toBeFalse();
            }
        }
    });
});

it('accepts an exact represented quotient without modifying an already integral candidate', function (): void {
    // Binary64 value is 31525197391593472, whose exact quotient is 2^52.
    // The canonical shortest decimal is 31525197391593470.
    $value = 31525197391593472.0;
    $check = new Divisor(7.0);
    expect($check->matches($value))->toBeFalse()
        ->and($check->matchesApproximately($value))->toBeTrue()
        ->and($check->matchesApproximately(-$value))->toBeTrue();
});

it('retains ordinary rounding tolerance, exact-decimal priority, and divisor conversion rules', function (): void {
    guardedArithmeticCall(static function (): void {
        $check = new Divisor('0.1');
        expect($check->matchesApproximately(0.1+0.2))->toBeTrue()
            ->and($check->matchesApproximately(0.29999999999999993))->toBeTrue()
            ->and($check->matchesApproximately(0.3000000000001))->toBeFalse()
            ->and($check->matchesApproximately('0.30000000000000004'))->toBeFalse()
            ->and($check->matchesApproximately('0.3'))->toBeTrue()
            ->and((new Divisor('0.10000000000000001'))->matchesApproximately(0.3))->toBeFalse()
            ->and((new Divisor(1))->matchesApproximately(1e-16))->toBeFalse()
            ->and((new Divisor('1e-10000'))->matchesApproximately(1))->toBeTrue()
            ->and((new Divisor(3))->matchesApproximately(INF))->toBeFalse();
    });
});

it('checks exact quotient error bounds for finite operands rather than a rounded difference', function (): void {
    // Powers of two make the exact errors easy to verify independently.
    $check = new Divisor(1.0);
    $step = 2.0 ** -52;
    expect($check->matchesApproximately(1.0+8*$step))->toBeTrue()
        ->and($check->matchesApproximately(1.0+9*$step))->toBeFalse()
        ->and($check->matchesApproximately(1.0-8*$step))->toBeTrue()
        ->and($check->matchesApproximately(1.0-9*$step))->toBeFalse();
    // Around 2^20, the absolute cap is stricter than the relative limit.
    $integer = 2.0 ** 20;
    $ulp = 2.0 ** -32;
    expect($check->matchesApproximately($integer+4*$ulp))->toBeTrue()
        ->and($check->matchesApproximately($integer+5*$ulp))->toBeFalse();
});

it('preserves the explicit native rounding compatibility contract without weakening strict divisibility', function (
    int|float|string $divisor,
    float $value,
    bool $exact,
    bool $strict,
    bool $rounded,
): void {
    foreach (roundedDivisibilityCases($divisor, $value, $exact, $strict, $rounded) as [$actual, $expected, $label]) {
        expect($actual)->toBe($expected, $label);
    }
})->with(roundedDivisibilityVectors());

it('does not relax nonfloat inputs in native rounded quotient mode', function (mixed $value, bool $expected): void {
    expect((new Divisor('0.1'))->matchesApproximately($value, useRoundedQuotient: true))->toBe($expected);
})->with([
    'exact decimal string' => ['0.3', true],
    'nearby decimal string' => ['0.30000000000000004', false],
    'integer' => [3, true],
    'null' => [null, false],
    'boolean' => [true, false],
    'array' => [[], false],
    'nonfinite' => [INF, false],
    'not a number' => [NAN, false],
]);
