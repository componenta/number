<?php

declare(strict_types=1);

use Componenta\Number\Number;
use Componenta\Number\NumericComparator as C;
use Componenta\Number\Exception\InvalidNumberException;

it('compares represented native values at integer boundaries without rounding either operand', function (): void {
    $lower = (float) PHP_INT_MIN;
    $upper = -$lower;
    foreach ([
        [PHP_INT_MIN, $lower, 0],
        [PHP_INT_MAX, $upper, -1],
        [PHP_INT_MIN, $lower * 2, 1],
        [PHP_INT_MAX, $upper * 2, -1],
        [0, -0.0, 0],
        [0, 5e-324, -1],
        [0, -5e-324, 1],
        [-1, -1.5, 1],
        [-1, -0.5, -1],
        [1, 1.5, -1],
        [1, 0.5, 1],
    ] as [$a, $b, $order]) {
        expect(C::compareNative($a, $b))->toBe($order)
            ->and(C::tryCompareNative($a, $b))->toBe($order)
            ->and(C::compareNative($b, $a))->toBe(-$order)
            ->and((new Number($a))->compareTo($b))->toBe($order)
            ->and((new Number($b))->equals($a))->toBe($order === 0);
    }
});

it('rejects nonnative and nonfinite operands without treating decimal strings as native values', function (): void {
    foreach ([null, false, true, [], new stdClass(), '1', INF, -INF, NAN] as $invalid) {
        expect(C::tryCompareNative($invalid, 0))->toBeNull()
            ->and(C::tryCompareNative(0, $invalid))->toBeNull();
    }
    expect(fn () => C::compareNative(NAN, 0))->toThrow(InvalidNumberException::class)
        ->and(fn () => C::compareNative(0, INF))->toThrow(InvalidNumberException::class);
});

it('keeps the decimal comparator explicit and compatible with decimal validation', function (): void {
    expect(C::compareDecimal(0.3, '0.3'))->toBe(0)
        ->and(C::tryCompareDecimal(0.3, '0.3'))->toBe(0)
        ->and(C::tryCompareDecimal('1e999999999999999999', '9e999999999999999998'))->toBe(1)
        ->and(C::tryCompareDecimal('1x', 0))->toBeNull()
        ->and(C::compareNative(0.3, 0.1 + 0.2))->toBe(-1)
        ->and(C::compareNative(1, 1))->toBe(0);
});

it('agrees with the integer value and subtraction on adjacent large native operands', function (): void {
    $f = 1000000000000000100.0;
    $exact = (int) '1000000000000000128';
    $decimal = (int) '1000000000000000100';
    expect(C::compareDecimal($f, $decimal))->toBe(0)
        ->and(C::compareNative($f, $decimal))->toBe(1)
        ->and(C::compareNative($f, $exact))->toBe(0)
        ->and(C::compareNative($f, $exact - 1))->toBe(1)
        ->and(C::compareNative($f, $exact + 1))->toBe(-1)
        ->and(C::compareNative(-$f, -$exact + 1))->toBe(-1)
        ->and(C::compareNative(9007199254740993, 9007199254740992.0))->toBe(1)
        ->and(C::compareNative(9007199254740992.0, 9007199254740993))->toBe(-1)
        ->and((new Number($f))->toInt())->toBe($exact)
        ->and((new Number($f))->equals($exact))->toBeTrue();
})->skip(PHP_INT_SIZE !== 8, 'Requires native integers beyond binary64 exact integer precision.');
