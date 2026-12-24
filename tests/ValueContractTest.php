<?php

declare(strict_types=1);

use Componenta\Number\BaseConverter;
use Componenta\Number\Number;
use Componenta\Number\NumberParser;
use Componenta\Number\NumericComparator;
use Componenta\Number\NumericRange;
use Componenta\Number\Exception\InvalidNumberException;
use Componenta\Number\Exception\NumberDivisionByZeroException;
use Componenta\Number\Exception\NumberDomainException;
use Componenta\Number\Exception\NumberOverflowException;

use function Componenta\Number\Tests\Support\floatResultBits;

require_once __DIR__.'/Support/ContractExpectations.php';

it('applies the same numeric operation to a native operand and an immutable Number operand', function (): void {
    $a = new Number(12);
    $b = new Number(5);
    expect($a->add($b)->value)->toBe(17)
        ->and($a->subtract($b)->value)->toBe(7)
        ->and($a->multiply($b)->value)->toBe(60)
        ->and($a->divide($b)->value)->toBe(2.4)
        ->and($a->integerDivide($b)->value)->toBe(2)
        ->and($a->remainder($b)->value)->toBe(2)
        ->and($a->modulo($b)->value)->toBe(2)
        ->and($b->power(new Number(3))->value)->toBe(125)
        ->and($b->power(new Number(0))->value)->toBe(1)
        ->and($a->compareTo($b))->toBe(1)
        ->and($b->compareTo($a))->toBe(-1)
        ->and($a->equals(new Number(12.0)))->toBeTrue()
        ->and($a->equals($b))->toBeFalse()
        ->and($a->value)->toBe(12)
        ->and($b->value)->toBe(5);
});

it('does not silently change the native type or mutate immutable values', function (): void {
    $integer = new Number(1);
    $float = new Number(1.0);
    expect($integer->power(0)->value)->toBe(1)
        ->and($integer->divide(1)->value)->toBe(1.0)
        ->and($integer->add($float)->value)->toBe(2.0)
        ->and($integer->multiply($float)->value)->toBe(1.0)
        ->and($integer->remainder($float)->value)->toBe(0.0)
        ->and(pack('E', $integer->remainder($float)->value))->toBe(pack('E', 0.0))
        ->and($integer->toFloat())->toBe(1.0)
        ->and($float->toInt())->toBe(1)
        ->and((new Number(1.5))->trunc()->value)->toBe(1.0)
        ->and((new Number(-1.5))->trunc()->value)->toBe(-1.0)
        ->and($integer->floor()->value)->toBe(1)
        ->and($integer->ceil()->value)->toBe(1)
        ->and($integer->isPositive())->toBeTrue()
        ->and((new Number(-1))->isNegative())->toBeTrue()
        ->and((new Number(-0.0))->sign())->toBe(0)
        ->and(Number::from($float))->toBe($float);
});

it('preserves canonical decimal ordering at large float magnitudes', function (): void {
    // The shortest decimal is 1000000000000000100, while the binary64
    // value is exactly 1000000000000000128. These are separate contracts.
    $value = new Number(1000000000000000100.0);
    expect(NumericComparator::compareDecimal($value->value,'1000000000000000100'))->toBe(0)
        ->and((new NumericRange('1000000000000000100','1000000000000000100'))->contains($value->value))->toBeTrue();
});

it('distinguishes a decimal order from native integer conversion at large float magnitudes', function (): void {
    $value = new Number(1000000000000000100.0);
    expect($value->equals(1000000000000000100))->toBeFalse()
        ->and($value->compareTo(1000000000000000100))->toBe(1)
        ->and($value->equals(1000000000000000128))->toBeTrue()
        ->and($value->compareTo(1000000000000000127))->toBe(1)
        ->and($value->compareTo(1000000000000000129))->toBe(-1)
        ->and($value->subtract(1000000000000000128)->value)->toBe(0.0)
        ->and(pack('E', $value->subtract(1000000000000000128)->value))->toBe(pack('E', 0.0))
        ->and($value->subtract(1000000000000000100)->value)->toBe(28.0)
        ->and($value->toInt())->toBe(1000000000000000128)
        ->and(NumberParser::parseInt('1000000000000000100'))->toBe(1000000000000000100);
})->skip(PHP_INT_SIZE !== 8, 'Requires a 64-bit native integer.');

it('preserves documented invalid-input, domain and range exception categories on the object API', function (): void {
    $zero = new Number(0);
    $one = new Number(1);
    $minimum = new Number(PHP_INT_MIN);
    expect(fn () => $one->add(INF))->toThrow(InvalidNumberException::class)
        ->and(fn () => $one->compareTo(NAN))->toThrow(InvalidNumberException::class)
        ->and(fn () => $one->integerDivide(new Number(0.5)))->toThrow(InvalidNumberException::class)
        ->and(fn () => $one->integerDivide($zero))->toThrow(NumberDivisionByZeroException::class)
        ->and(fn () => $one->modulo($zero))->toThrow(NumberDivisionByZeroException::class)
        ->and(fn () => $zero->power(new Number(-1)))->toThrow(NumberDivisionByZeroException::class)
        ->and(fn () => (new Number(-1))->sqrt())->toThrow(NumberDomainException::class)
        ->and(fn () => $minimum->integerDivide(-1))->toThrow(NumberOverflowException::class)
        ->and(fn () => $minimum->negate())->toThrow(NumberOverflowException::class)
        ->and(fn () => (new Number((float) PHP_INT_MAX+1.0))->toInt())->toThrow(NumberOverflowException::class);
});

it('treats the radix as the entire digit alphabet rather than interpreting prefixes', function (): void {
    expect(BaseConverter::parse('0xFF',36))->toBe(43323)
        ->and(BaseConverter::format(43323,36))->toBe('xff')
        ->and(fn () => BaseConverter::parse('0xFF',16))->toThrow(InvalidNumberException::class)
        ->and(fn () => BaseConverter::parse(' 42',10))->toThrow(InvalidNumberException::class);
});

it('truncates fractions between negative one and one toward zero while preserving the float sign', function (float $value, string $expected): void {
    expect(floatResultBits((new Number($value))->trunc()->value))->toBe($expected);
})->with([
    [-0.25, '8000000000000000'],
    [-5e-324, '8000000000000000'],
    [0.25, '0000000000000000'],
    [5e-324, '0000000000000000'],
]);
