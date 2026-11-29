<?php

declare(strict_types=1);

use Componenta\Number\Number;
use Componenta\Number\Exception\InvalidNumberException;
use Componenta\Number\Exception\NumberDivisionByZeroException;
use Componenta\Number\Exception\NumberDomainException;
use Componenta\Number\Exception\NumberOverflowException;

it('rounds arithmetic over original native operands without pre-rounding integer inputs', function (
    string $method, bool $leftInt, string $left, bool $rightInt, string $right, string $expected
): void {
    // Independent Fraction oracle; the flags distinguish integer lexemes
    // from exact binary64 bit patterns and avoid dependence on PHP parsing.
    $a = $leftInt ? (int) $left : unpack('Evalue', hex2bin($left))['value'];
    $b = $rightInt ? (int) $right : unpack('Evalue', hex2bin($right))['value'];
    expect(bin2hex(pack('E', (new Number($a))->$method($b)->value)))->toBe($expected)
        ->and((new Number($a))->$method(new Number($b))->isFloat())->toBeTrue()
        ->and(bin2hex(pack('E', (new Number($a))->$method(new Number($b))->value)))->toBe($expected);
})->with([
    ['add', true, '9007199254740993', false, 'c340000000000000', '3ff0000000000000'],
    ['subtract', true, '9007199254740993', false, '4340000000000000', '3ff0000000000000'],
    ['subtract', false, '4340000000000000', true, '9007199254740993', 'bff0000000000000'],
    ['subtract', true, '9223372036854775807', false, '43e0000000000000', 'bff0000000000000'],
    ['add', true, '-9223372036854775807', false, '43e0000000000000', '3ff0000000000000'],
    ['multiply', true, '9007199254740993', false, '3fe8000000000000', '4338000000000001'],
    ['multiply', true, '-9007199254740993', false, '3fe8000000000000', 'c338000000000001'],
    ['multiply', true, '9007199254740993', false, '3ff8000000000000', '4348000000000001'],
    ['divide', true, '9007199254740993', true, '3', '4325555555555556'],
    ['divide', true, '9007199254740993', false, '4008000000000000', '4325555555555556'],
    ['divide', false, '4008000000000000', true, '9007199254740993', '3cb7ffffffffffff'],
    ['divide', true, '9223372036854775807', true, '9007199254740993', '408fffffffffffff'],
    ['divide', true, '9223372036854775807', true, '3', '43c5555555555555'],
    ['remainder', true, '9007199254740993', false, '4000000000000000', '3ff0000000000000'],
    ['remainder', true, '-9007199254740993', false, '4000000000000000', 'bff0000000000000'],
    ['remainder', false, '4340000000000000', true, '9007199254740993', '4340000000000000'],
    ['remainder', true, '9223372036854775807', false, '43e0000000000000', '43e0000000000000'],
    ['remainder', true, '-9223372036854775807', false, '43e0000000000000', 'c3e0000000000000'],
    ['remainder', true, '9007199254740993', false, '3fd0000000000000', '0000000000000000'],
    ['remainder', true, '-9007199254740993', false, '3fd0000000000000', '8000000000000000'],
    ['remainder', true, '9007199254740993', false, '3ff8000000000000', '0000000000000000'],
    ['remainder', false, 'bff8000000000000', true, '9007199254740993', 'bff8000000000000'],
    ['multiply', true, '9007199254740993', false, '8000000000000000', '8000000000000000'],
    ['divide', false, '8000000000000000', true, '9007199254740993', '8000000000000000'],
])->skip(PHP_INT_SIZE !== 8, 'Requires a lossy 64-bit native integer.');

it('validates exceptional operands before using exact mixed arithmetic', function (): void {
    $number = new Number((int) '9007199254740993');
    foreach (['add', 'subtract', 'multiply', 'divide', 'remainder', 'power'] as $method) {
        foreach ([NAN, INF, -INF] as $invalid) {
            expect(fn () => $number->$method($invalid))->toThrow(InvalidNumberException::class);
        }
    }
    expect(fn () => $number->divide(-0.0))->toThrow(NumberDivisionByZeroException::class)
        ->and(fn () => $number->remainder(0.0))->toThrow(NumberDivisionByZeroException::class)
        ->and(fn () => $number->multiply(PHP_FLOAT_MAX))->toThrow(NumberOverflowException::class)
        ->and(fn () => $number->divide(5e-324))->toThrow(NumberOverflowException::class)
        ->and(fn () => $number->negate()->power(0.5))->toThrow(NumberDomainException::class);
})->skip(PHP_INT_SIZE !== 8, 'Requires a lossy 64-bit native integer.');
