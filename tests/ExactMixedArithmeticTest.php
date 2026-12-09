<?php

declare(strict_types=1);

use Componenta\Number\Number;
use Componenta\Number\Exception\InvalidNumberException;
use Componenta\Number\Exception\NumberDivisionByZeroException;
use Componenta\Number\Exception\NumberDomainException;
use Componenta\Number\Exception\NumberOverflowException;

use function Componenta\Number\Tests\Support\guardedArithmeticCall;

use function Componenta\Number\Tests\Support\floatResultBits;

require_once __DIR__.'/Support/ContractExpectations.php';

require_once __DIR__.'/Support/ArithmeticCompletion.php';

it('rounds arithmetic over original native operands without pre-rounding integer inputs', function (
    string $method, bool $leftInt, string $left, bool $rightInt, string $right, string $expected
): void {
    // Independent Fraction oracle; the flags distinguish integer lexemes
    // from exact binary64 bit patterns and avoid dependence on PHP parsing.
    $a = $leftInt ? (int) $left : unpack('Evalue', hex2bin($left))['value'];
    $b = $rightInt ? (int) $right : unpack('Evalue', hex2bin($right))['value'];
    $raw = guardedArithmeticCall(static fn (): Number => (new Number($a))->$method($b));
    $wrapped = guardedArithmeticCall(static fn (): Number => (new Number($a))->$method(new Number($b)));
    expect(floatResultBits($raw->value))->toBe($expected)
        ->and(floatResultBits($wrapped->value))->toBe($expected);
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

it('rounds square and cube roots of the original large native integer rather than its rounded float', function (string $input, string $square, string $cube): void {
    // Independent exact integer square/cube-root rounding.
    $number = new Number((int) $input);
    expect(floatResultBits($number->sqrt()->value))->toBe($square)
        ->and(floatResultBits($number->cbrt()->value))->toBe($cube);
})->with([
    ['1191210932583986518', '41d04375cd181f94', '41302cd9d39cf7f6'],
    ['6604564078920482557', '41e325c2e69bf2c1', '413ca0f1bd48b301'],
    ['2616647530547758253', '41d81aacdd375fe7', '413506cd6eee18e5'],
])->skip(PHP_INT_SIZE !== 8, 'Requires a lossy 64-bit native integer.');

it('preserves a lossy integer base through represented integral and fractional powers', function (string $input, int|float $exponent, string $expected): void {
    // Independently evaluated using exact rationals for integral exponents
    // and 120-digit Decimal for the dyadic fractional cases.
    expect(floatResultBits((new Number((int) $input))->power($exponent)->value))->toBe($expected);
})->with([
    ['9007199254740993', 1.5, '44e6a09e667f3bce'],
    ['9223372036854775807', 1.5, '45d6a09e667f3bcd'],
    ['9007199254740993', -1, '3c9fffffffffffff'],
    ['9007199254740993', 0.75, '426ae89f995ad3ae'],
    ['9223372036854775807', 0.25, '40eae89f995ad3ad'],
    ['9007199254740993', 2.0, '4690000000000001'],
    ['-9007199254740993', 3.0, 'c9e0000000000002'],
    ['-9007199254740993', -3, 'b5fffffffffffffd'],
])->skip(PHP_INT_SIZE !== 8, 'Requires a lossy 64-bit native integer.');

it('keeps a negative lossy integer outside the real square-root domain', function (): void {
    // Even though the magnitude needs the exact-integer fallback, the
    // public real-number domain must still reject the negative operand.
    expect(fn () => (new Number((int) '-9007199254740993'))->sqrt())
        ->toThrow(NumberDomainException::class);
})->skip(PHP_INT_SIZE !== 8, 'Requires a lossy 64-bit native integer.');

it('preserves parity of negative native integer exponents for a lossy negative base', function (int $exponent, string $expected): void {
    // Python Fraction over the original integer (no conversion of the
    // base to binary64). The underflow cases also distinguish both zero signs.
    $number = new Number((int) '-9007199254740993');
    expect(floatResultBits($number->power($exponent)->value))->toBe($expected)
        ->and(floatResultBits($number->power((float) $exponent)->value))->toBe($expected);
})->with([
    [-2, '394ffffffffffffe'],
    [-19, '80ffffffffffffed'],
    [-20, '0000000000004000'],
    [-21, '8000000000000000'],
    [-22, '0000000000000000'],
])->skip(PHP_INT_SIZE !== 8, 'Requires a lossy 64-bit native integer.');

it('preserves the signs of exact zero results with either sign of a lossy native integer', function (): void {
    $positive = (int) '9007199254740993';
    foreach ([
        [0.0, $positive, '0000000000000000', '0000000000000000'],
        [-0.0, $positive, '8000000000000000', '8000000000000000'],
        [0.0, -$positive, '8000000000000000', '0000000000000000'],
        [-0.0, -$positive, '0000000000000000', '8000000000000000'],
    ] as [$zero, $integer, $productSign, $remainderSign]) {
        $value = new Number($zero);
        expect(floatResultBits($value->multiply($integer)->value))->toBe($productSign)
            ->and(floatResultBits((new Number($integer))->multiply($zero)->value))->toBe($productSign)
            ->and(floatResultBits($value->divide($integer)->value))->toBe($productSign)
            ->and(floatResultBits($value->remainder($integer)->value))->toBe($remainderSign);
    }
})->skip(PHP_INT_SIZE !== 8, 'Requires a lossy 64-bit native integer.');
