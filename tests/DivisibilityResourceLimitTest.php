<?php

declare(strict_types=1);

use Componenta\Number\Divisor;
use Componenta\Number\NumericComparator as C;
use Componenta\Number\Exception\InvalidNumberException;
use Componenta\Number\Exception\NumberResourceLimitException;

use function Componenta\Number\Tests\Support\restoreNumericPayload;

require_once __DIR__.'/Support/ContractExpectations.php';

it('enforces a byte budget before parsing either decimal divisibility operand', function (): void {
    $d = new Divisor('3', maxInputLength: 4);
    expect($d->matches(' 12 '))->toBeTrue()
        ->and($d->matches('0000'))->toBeTrue()
        ->and($d->matches('1234'))->toBeFalse()
        ->and(fn () => $d->matches('  12 '))->toThrow(NumberResourceLimitException::class)
        ->and(fn () => $d->matches('00000'))->toThrow(NumberResourceLimitException::class)
        ->and(fn () => $d->matchesApproximately('00000'))->toThrow(NumberResourceLimitException::class)
        ->and(fn () => $d->matchesApproximately('00000', useRoundedQuotient: true))->toThrow(NumberResourceLimitException::class)
        ->and(fn () => new Divisor('00003', 4))->toThrow(NumberResourceLimitException::class)
        ->and(fn () => new Divisor('1', 0))->toThrow(InvalidNumberException::class)
        ->and(fn () => new Divisor('1', -1))->toThrow(InvalidNumberException::class)
        ->and(fn () => C::isMultipleOf('00012', '3', 4))->toThrow(NumberResourceLimitException::class)
        ->and(fn () => C::isMultipleOf(0, '00003', 4))->toThrow(NumberResourceLimitException::class);
});

it('bounds the default divisibility work without treating rejected values as mathematically false', function (): void {
    // The documented default is a public resource contract, not an
    // implementation-derived test expectation.
    $allowed = '3' . str_repeat('0', 4095);
    $oversized = $allowed . '0';
    expect((new Divisor(3))->matches($allowed))->toBeTrue()
        ->and(fn () => (new Divisor(3))->matches($oversized))->toThrow(NumberResourceLimitException::class)
        ->and(fn () => new Divisor($oversized))->toThrow(NumberResourceLimitException::class)
        ->and(C::isMultipleOf($oversized, 3, maxInputLength: null))->toBeTrue();
});

it('supports trusted long values and never applies the textual byte limit to native scalars', function (): void {
    $long = '1' . str_repeat('0', 6000) . 'e-6000';
    expect((new Divisor($long, null))->matches(3))->toBeTrue()
        ->and((new Divisor(1, 1))->matches(PHP_INT_MAX))->toBeTrue()
        ->and((new Divisor(1, 1))->matches(1.0))->toBeTrue()
        ->and((new Divisor(1, 1))->matches([]))->toBeFalse()
        ->and(C::compareDecimal($long, 1))->toBe(0);
});

it('round trips the length budget and rejects a missing or invalid limit', function (): void {
    foreach ([2, null] as $limit) {
        $copy = unserialize(serialize(new Divisor(3, $limit)));
        expect($copy->maxInputLength)->toBe($limit)
            ->and($copy->matches('12'))->toBeTrue();
        if ($limit === null) {
            expect($copy->matches('00012'))->toBeTrue();
        } else {
            expect(fn () => $copy->matches('00012'))->toThrow(NumberResourceLimitException::class);
        }
    }
    $bounded = unserialize(serialize(new Divisor(3)));
    expect($bounded->maxInputLength)->toBe(4096)
        ->and($bounded->matches('12'))->toBeTrue()
        ->and(fn () => $bounded->matches(str_repeat('0', 4096) . '3'))->toThrow(NumberResourceLimitException::class)
        ->and(fn () => restoreNumericPayload(Divisor::class, [3]))->toThrow(InvalidNumberException::class);
    foreach ([false, '4', -1, 0, []] as $badLimit) {
        expect(fn () => restoreNumericPayload(Divisor::class, [3, $badLimit]))->toThrow(InvalidNumberException::class);
    }
});


it('retains the input budget and both approximation policies through serialization', function (): void {
    $original = new Divisor(7.0, maxInputLength: 4);
    $prior = ini_get('serialize_precision');
    try {
        ini_set('serialize_precision', '3');
        $restored = unserialize(serialize($original), ['allowed_classes' => [Divisor::class]]);
        $value = 63050394783186944.0;
        expect($restored->maxInputLength)->toBe(4)
            ->and($restored->divisor)->toBe(7.0)
            ->and($restored->matches($value))->toBeFalse()
            ->and($restored->matchesApproximately($value))->toBeTrue()
            ->and($restored->matchesApproximately($value, useRoundedQuotient: true))->toBeTrue()
            ->and($restored->matches('0014'))->toBeTrue()
            ->and(fn () => $restored->matchesApproximately('00014', useRoundedQuotient: true))
            ->toThrow(NumberResourceLimitException::class);
    } finally {
        ini_set('serialize_precision', (string) $prior);
    }
});
