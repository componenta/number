<?php

declare(strict_types=1);

use Componenta\Number\Exception\InvalidNumberException;
use Componenta\Number\NumericRange;
use Componenta\Number\NumericSequence;
use Componenta\Number\Percentage;

use function Componenta\Number\Tests\Support\floatResultBits;
use function Componenta\Number\Tests\Support\restoreNumericPayload;

require_once __DIR__.'/Support/ContractExpectations.php';

it('rejects invalid range candidates even when both bounds are native integers', function (): void {
    $range = new NumericRange(0, 1);
    foreach ([false, true, null, [], new stdClass(), '', 'bad', NAN, INF, -INF] as $invalid) {
        expect($range->contains($invalid))->toBeFalse();
    }
    foreach (['', 'bad', NAN, INF, -INF] as $invalid) {
        expect(fn () => $range->clamp($invalid))->toThrow(InvalidNumberException::class);
    }
});

it('uses canonical decimal ordering when one native bound or candidate cannot be compared losslessly as float', function (): void {
    $minimum = (int) '9007199254740993';
    $maximum = (int) '9007199254740994';
    $integerRange = new NumericRange($minimum, $maximum);
    $mixedRange = new NumericRange(9007199254740992.0, $maximum, false, true);
    $singleton = new NumericRange((int) '9007199254740992', 9007199254740992.0);
    expect($integerRange->contains(9007199254740992.0))->toBeFalse()
        ->and($integerRange->clamp(9007199254740992.0))->toBe($minimum)
        ->and($integerRange->contains('9007199254740992.9'))->toBeFalse()
        ->and($integerRange->clamp('9007199254740992.9'))->toBe($minimum)
        ->and($mixedRange->contains($minimum))->toBeTrue()
        ->and($singleton->contains($minimum))->toBeFalse()
        ->and($singleton->clamp($minimum))->toBe(9007199254740992.0);
})->skip(PHP_INT_SIZE !== 8, 'Requires a native integer above binary64 exact integer precision.');

it('preserves the original signed zero at a closed upper endpoint', function (): void {
    $range = new NumericRange(-1.0, -0.0);
    expect(bin2hex(pack('E', $range->clamp(0.0))))->toBe('0000000000000000')
        ->and(bin2hex(pack('E', $range->clamp(-0.0))))->toBe('8000000000000000')
        ->and(bin2hex(pack('E', $range->clamp(5e-324))))->toBe('8000000000000000');
});

it('preserves a singleton sequence and rejects every mixed native type in restored sequence state', function (): void {
    foreach ([1, -1] as $step) {
        expect(iterator_to_array(NumericSequence::integers(0, 0, $step)))->toBe([0])
            ->and(iterator_to_array(NumericSequence::floats(0.0, 0.0, (float) $step)))->toBe([0.0]);
    }
    foreach ([[0, 2, 1.0], [0, 2.0, 1], [0.0, 2, 1], [0.0, 2.0, 1], [0.0, 2, 1.0], [0, 2.0, 1.0]] as $data) {
        expect(fn () => restoreNumericPayload(NumericSequence::class, $data))->toThrow(InvalidNumberException::class);
    }
});

it('preserves exact positive and negative hundred percent identities without native double rounding', function (): void {
    // For 123.45, dividing by 100 and multiplying back changes the
    // represented value. At +/-100% the exact identity must be preserved.
    foreach ([123.45, -123.45, 0.0, -0.0, 5e-324, PHP_FLOAT_MAX] as $value) {
        expect(pack('E', Percentage::of($value, 100.0)))->toBe(pack('E', $value))
            ->and(pack('E', Percentage::of($value, -100.0)))->toBe(pack('E', -$value));
    }
    expect(Percentage::of(100.0, 99.0))->toBe(99.0)
        ->and(Percentage::of(100.0, 101.0))->toBe(101.0)
        ->and(Percentage::of(100.0, -99.0))->toBe(-99.0)
        ->and(Percentage::of(100.0, -101.0))->toBe(-101.0);
    // A finite ratio must not overflow merely because part*100 does.
    expect(Percentage::ratio(PHP_FLOAT_MAX, PHP_FLOAT_MAX))->toBe(100.0);
});


it('enforces homogeneous decoded sequence types in lossless serialized state', function (): void {
    // All three tagged representations are valid separately. Rejecting a
    // mixed state must come from the sequence contract, not invalid encoding.
    $zero = ['float' => '8000000000000000'];
    $two = ['float' => '4000000000000000'];
    $one = ['float' => '3ff0000000000000'];

    $sequence = restoreNumericPayload(NumericSequence::class, [$zero, $two, $one]);
    expect(floatResultBits($sequence->start))->toBe('8000000000000000')
        ->and(floatResultBits($sequence->end))->toBe('4000000000000000')
        ->and(floatResultBits($sequence->step))->toBe('3ff0000000000000');

    foreach ([
        [-0.0, $two, $one],
        [$zero, 2.0, $one],
        [$zero, $two, 1.0],
        [-0.0, $two, 1.0],
        [$zero, 2, 1],
        [0, $two, 1],
        [0, 2, $one],
        [$zero, $two, 1],
        [$zero, 2, $one],
        [0, $two, $one],
    ] as $state) {
        expect(fn () => restoreNumericPayload(NumericSequence::class, $state))
            ->toThrow(InvalidNumberException::class);
    }
});
