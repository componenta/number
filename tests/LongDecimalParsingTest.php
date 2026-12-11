<?php

declare(strict_types=1);

use Componenta\Number\Divisor;
use Componenta\Number\Number;
use Componenta\Number\NumberParser as P;
use Componenta\Number\Exception\InvalidNumberException;
use Componenta\Number\Exception\NumberOverflowException;

it('converts compensated long decimal coefficients and fractions without clamping their exponents', function (): void {
    foreach ([1023, 1024, 1025, 19998, 19999, 20000, 20001, 50000] as $length) {
        $zeros = str_repeat('0', $length);
        $integer = '12345' . $zeros . 'e-' . $length;
        $fraction = '-0.' . $zeros . '12345e+' . ($length + 5);
        expect(P::parseFloat($integer))->toBe(12345.0)
            ->and(P::parse($fraction))->toBe(-12345.0)
            ->and(Number::from($integer)->value)->toBe(12345.0)
            ->and(P::parseInt($integer))->toBe(12345)
            ->and(P::parseInt($fraction))->toBe(-12345);
    }
});

it('retains the side of an exact binary64 midpoint even when the first differing digit is distant', function (): void {
    // 1 + 2^-53 is exactly halfway from 1 to its next binary64 neighbor.
    $half = '1.00000000000000011102230246251565404236316680908203125';
    $below = '1.00000000000000011102230246251565404236316680908203124';
    foreach ([1025, 20000] as $length) {
        $tie = $half . str_repeat('0', $length);
        $above = $tie . '1';
        $less = $below . str_repeat('9', $length);
        expect(bin2hex(pack('E', P::parseFloat($tie))))->toBe('3ff0000000000000')
            ->and(bin2hex(pack('E', P::parseFloat($above))))->toBe('3ff0000000000001')
            ->and(bin2hex(pack('E', P::parseFloat($less))))->toBe('3ff0000000000000')
            ->and(bin2hex(pack('E', P::parseFloat('-' . $tie))))->toBe('bff0000000000000')
            ->and(bin2hex(pack('E', P::parseFloat('-' . $above))))->toBe('bff0000000000001');
    }
});

it('preserves signed zero and distinguishes malformed long strings from unrepresentable values', function (): void {
    $zeros = str_repeat('0', 20000);
    $exponent = str_repeat('9', 1025);
    expect(bin2hex(pack('E', P::parseFloat(" \t-0." . $zeros . 'e+' . $exponent . "\n"))))->toBe('8000000000000000')
        ->and(bin2hex(pack('E', P::parseFloat('0.' . $zeros . 'e-' . $exponent))))->toBe('0000000000000000')
        ->and(fn () => P::parseFloat('1e+' . $exponent))->toThrow(NumberOverflowException::class)
        ->and(fn () => P::parseFloat('1e-' . $exponent))->toThrow(NumberOverflowException::class)
        ->and(fn () => P::parseFloat('1' . $zeros . 'e-19691'))->toThrow(NumberOverflowException::class)
        ->and(fn () => P::parseFloat('1' . $zeros . 'e-20324'))->toThrow(NumberOverflowException::class)
        ->and(fn () => P::parseFloat('1' . $zeros . 'e-20000x'))->toThrow(InvalidNumberException::class)
        ->and(P::tryParseFloat('1e-' . $exponent))->toBeNull()
        ->and(P::tryParseFloat('1' . $zeros . 'e-20000'))->toBe(1.0)
        ->and(P::tryParseFloat('1' . $zeros . 'e-20324'))->toBeNull();
});

it('uses the same floating conversion for equivalent divisors regardless of decimal spelling', function (): void {
    $long = '1' . str_repeat('0', 20000) . 'e-20000';
    $value = 1.0 + PHP_FLOAT_EPSILON;
    $divisor = new Divisor($long, maxInputLength: null);
    expect($divisor->matches(3))->toBeTrue()
        ->and($divisor->matches($value))->toBeFalse()
        ->and($divisor->matchesApproximately($value))->toBeTrue()
        ->and($divisor->matchesApproximately($value, useRoundedQuotient: true))->toBe((float) $long === 1.0)
        ->and($divisor->matchesApproximately('3', useRoundedQuotient: true))->toBeTrue()
        ->and($divisor->matchesApproximately(1.01))->toBeFalse()
        ->and($divisor->matchesApproximately('1.0000000000000002'))->toBeFalse()
        ->and((new Divisor('1e' . str_repeat('9', 1025)))->matchesApproximately($value))->toBeFalse();
});

it('accepts long compensated finite boundary decimals and rejects true rounding overflow or underflow', function (): void {
    $zeros = str_repeat('0', 1100);
    foreach ([
        ['1.7976931348623157' . $zeros . 'e308', '7fefffffffffffff'],
        ['1.7976931348623158' . $zeros . 'e308', '7fefffffffffffff'],
        ['-1.7976931348623157' . $zeros . 'e308', 'ffefffffffffffff'],
        ['5' . $zeros . 'e-1424', '0000000000000001'],
        ['-5' . $zeros . 'e-1424', '8000000000000001'],
        ['2.4703282292062328' . $zeros . 'e-324', '0000000000000001'],
        ['-2.4703282292062328' . $zeros . 'e-324', '8000000000000001'],
    ] as [$input, $bits]) {
        expect(bin2hex(pack('E', P::parseFloat($input))))->toBe($bits)
            ->and(bin2hex(pack('E', P::tryParseFloat($input))))->toBe($bits);
    }
    foreach ([
        '1.7976931348623159' . $zeros . 'e308',
        '2.4703282292062327' . $zeros . 'e-324',
        '-2.4703282292062327' . $zeros . 'e-324',
    ] as $input) {
        expect(fn () => P::parseFloat($input))->toThrow(NumberOverflowException::class)
            ->and(P::tryParseFloat($input))->toBeNull();
    }
});

it('allows nonzero long decimals below the subnormal range to round to signed zero only when requested', function (): void {
    $positive = str_repeat('0', 1100) . '1e-400';
    $negative = '-' . $positive;

    foreach ([$positive => '0000000000000000', $negative => '8000000000000000'] as $literal => $bits) {
        expect(bin2hex(pack('E', P::parseFloat($literal, allowUnderflow: true))))->toBe($bits)
            ->and(bin2hex(pack('E', P::tryParseFloat($literal, allowUnderflow: true))))->toBe($bits)
            ->and(fn () => P::parseFloat($literal))->toThrow(NumberOverflowException::class)
            ->and(P::tryParseFloat($literal))->toBeNull();
    }
});

