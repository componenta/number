<?php

declare(strict_types=1);

use Componenta\Number\Divisor;
use Componenta\Number\NumericComparator;

use function Componenta\Number\Tests\Support\guardedArithmeticCall;

require_once __DIR__.'/Support/ArithmeticCompletion.php';

it('matches independent BigInt divisibility across limb and factor block boundaries', function (): void {
    $rows = json_decode(
        file_get_contents(__DIR__.'/Fixtures/divisibility-limbs-oracle.json'),
        true,
        flags: JSON_THROW_ON_ERROR,
    );

    foreach ($rows as [$value, $divisor, $expected, $label]) {
        guardedArithmeticCall(static function () use ($value, $divisor, $expected, $label): void {
            $prepared = new Divisor($divisor);
            expect($prepared->matches($value))->toBe($expected, $label)
                ->and($prepared->matches($value))->toBe($expected, $label)
                ->and(NumericComparator::isMultipleOf($value, $divisor))->toBe($expected, $label);
        });
    }
});

it('keeps a reusable divisor correct across direct and factored scale paths', function (): void {
    $divisor = new Divisor('272');
    expect($divisor->matches('816'))->toBeTrue()
        ->and($divisor->matches('17e4'))->toBeTrue()
        ->and($divisor->matches('17e3'))->toBeFalse()
        ->and($divisor->matches('272.0'))->toBeTrue()
        ->and($divisor->matches('271.9'))->toBeFalse()
        ->and($divisor->matches('34e3'))->toBeTrue()
        ->and($divisor->matches('19e6'))->toBeFalse();
});

it('rejects a fractional quotient when the dividend has the finer decimal scale', function (): void {
    $divisor = new Divisor('2.50');

    expect($divisor->matches(2.75))->toBeFalse()
        ->and($divisor->matches('5.000'))->toBeTrue()
        ->and(NumericComparator::isMultipleOf(2.75, '2.50'))->toBeFalse();
});

it('rejects a larger scaled decimal with a nondivisible coefficient', function (): void {
    // The divisor is coprime to ten, so the decimal shift cannot make
    // the smaller nonzero coefficient divisible.
    $divisor = new Divisor('1' . str_repeat('0', 35) . '1');

    $matches = guardedArithmeticCall(
        static fn (): bool => $divisor->matches('1000000000000000001e20'),
    );

    expect($matches)->toBeFalse();
});
