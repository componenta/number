<?php
declare(strict_types=1);

use Componenta\Number\Number;
use Componenta\Number\FloatMath as F;
use Componenta\Number\Exception\InvalidNumberException;
use Componenta\Number\Exception\NumberOverflowException;
use Componenta\Number\Exception\NumberDomainException;
use Componenta\Number\Exception\NumberDivisionByZeroException;

it('preserves value identity and checks integer arithmetic', function (): void {
    $n = Number::from('12');
    expect(Number::from($n))->toBe($n)
        ->and($n->add(2)->multiply(3)->subtract(4)->value)->toBe(38)
        ->and($n->value)->toBe(12)
        ->and($n->divide(3)->value)->toBe(4.0)
        ->and($n->integerDivide(5)->value)->toBe(2)
        ->and($n->power(2)->value)->toBe(144)
        ->and($n->power(-1)->value)->toBe(1 / 12)
        ->and((new Number(-7))->modulo(3)->value)->toBe(2)
        ->and((new Number(5.5))->remainder(2)->value)->toBe(1.5)
        ->and(fn () => (new Number(PHP_INT_MAX))->add(1))->toThrow(NumberOverflowException::class)
        ->and(fn () => $n->integerDivide(0.5))->toThrow(InvalidNumberException::class)
        ->and(fn () => $n->divide(-0.0))->toThrow(NumberDivisionByZeroException::class);
});

it('keeps float domains finite and rejects invalid results', function (): void {
    expect(fn () => new Number(NAN))->toThrow(InvalidNumberException::class)
        ->and(fn () => new Number(INF))->toThrow(InvalidNumberException::class)
        ->and(fn () => F::multiply(PHP_FLOAT_MAX, 2.0))->toThrow(NumberOverflowException::class)
        ->and(fn () => F::sqrt(-1))->toThrow(NumberDomainException::class)
        ->and(fn () => F::power(-1, 0.5))->toThrow(NumberDomainException::class)
        ->and(fn () => F::power(0, -1))->toThrow(NumberDivisionByZeroException::class)
        ->and(F::cbrt(-8))->toBe(-2.0)
        ->and(F::isApproximatelyEqual(F::distance2D(0, 0, 3e200, 4e200), 5e200))->toBeTrue()
        ->and(F::distance3D(0,0,0,2,3,6))->toBe(7.0);
});

it('rounds with explicit modes and distinguishes integral values from integer types', function (): void {
    $n = new Number(2.5);
    expect($n->round(0,RoundingMode::HalfEven)->value)->toBe(2.0)
        ->and($n->round()->value)->toBe(3.0)
        ->and($n->floor()->value)->toBe(2.0)
        ->and((new Number(-2.5))->trunc()->value)->toBe(-2.0)
        ->and((new Number(25))->round(-1,RoundingMode::HalfEven)->value)->toBe(20)
        ->and((new Number(2.0))->isIntegral())->toBeTrue()
        ->and((new Number(2.0))->isInteger())->toBeFalse()
        ->and((new Number(2.0))->equals(2))->toBeTrue()
        ->and((new Number(2.0))->toInt())->toBe(2)
        ->and(fn () => $n->toInt())->toThrow(InvalidNumberException::class);
});

it('interpolates and compares safely at extreme bounds', function (): void {
    expect(F::lerp(-PHP_FLOAT_MAX,PHP_FLOAT_MAX,0.5))->toBe(0.0)
        ->and(F::map(0,-PHP_FLOAT_MAX,PHP_FLOAT_MAX,0,100))->toBe(50.0)
        ->and(F::map(5,0,10,10,0))->toBe(5.0)
        ->and(F::isApproximatelyEqual(0.1+0.2,0.3))->toBeTrue()
        ->and(F::isApproximatelyEqual(0.1+0.2,0.3,0,0))->toBeFalse()
        ->and(F::isApproximatelyEqual(PHP_FLOAT_MAX,-PHP_FLOAT_MAX,0,1))->toBeFalse()
        ->and(F::isApproximatelyEqual(0,PHP_FLOAT_MIN,PHP_FLOAT_MIN,0))->toBeTrue()
        ->and(fn () => F::map(0,0,0,0,1))->toThrow(NumberDomainException::class)
        ->and(fn () => F::lerp(0,1,2))->toThrow(NumberDomainException::class)
        ->and(fn () => F::isApproximatelyEqual(1,1,-1))->toThrow(InvalidNumberException::class);
});

it('serializes a finite numeric scalar and restores a valid object', function (): void {
    $n = new Number(1.25);
    expect(json_encode($n, JSON_THROW_ON_ERROR))->toBe('1.25')
        ->and((float)(string)$n)->toBe(1.25)
        ->and(unserialize(serialize($n))->value)->toBe(1.25);
});
