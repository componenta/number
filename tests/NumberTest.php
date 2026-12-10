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
        ->and(bin2hex(pack('E', F::distance2D(0, 0, 3e200, 4e200))))->toBe('699a20df0dcd3af0')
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
    expect(pack('E', F::lerp(-PHP_FLOAT_MAX,PHP_FLOAT_MAX,0.5)))->toBe(pack('E', 0.0))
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
    $previous = ini_get('serialize_precision');

    try {
        // JSON's wire spelling is a PHP configuration-dependent operation.
        // Control that configuration instead of assuming the runner default.
        ini_set('serialize_precision', '-1');
        expect($n->jsonSerialize())->toBe(1.25)
            ->and(json_encode($n, JSON_THROW_ON_ERROR))->toBe('1.25');

        foreach (['-1', '1'] as $precision) {
            ini_set('serialize_precision', $precision);
            $restored = unserialize(serialize($n), ['allowed_classes' => [Number::class]]);
            expect($restored)->toBeInstanceOf(Number::class)
                ->and($restored->value)->toBe(1.25)
                ->and($n->jsonSerialize())->toBe(1.25)
                ->and((float) (string) $n)->toBe(1.25)
                ->and(ini_get('serialize_precision'))->toBe($precision);
        }
    } finally {
        ini_set('serialize_precision', (string) $previous);
    }
});


it('retains integer exponent parity in floating point power', function (): void {
    expect(F::power(-2.0,3))->toBe(-8.0)
        ->and(F::power(-2.0,-3))->toBe(-0.125)
        ->and(F::power(-2.0,4))->toBe(16.0)
        ->and(fdiv(1.0,F::power(-0.0,3)))->toBe(-INF)
        ->and(fdiv(1.0,F::power(-0.0,4)))->toBe(INF)
        ->and(F::power(-1.0,PHP_INT_MAX))->toBe(-1.0)
        ->and(F::power(-1.0,PHP_INT_MIN))->toBe(1.0)
        ->and((new Number(-1))->power(-PHP_INT_MAX)->value)->toBe(-1.0)
        ->and((new Number(-1.0))->power(PHP_INT_MAX)->value)->toBe(-1.0)
        ->and(fn () => F::power(0.0,-1))->toThrow(NumberDivisionByZeroException::class);
});

it('avoids cancellation near either interpolation endpoint', function (): void {
    $position = 1.0 - PHP_FLOAT_EPSILON / 2.0;
    // Independently computed from Python Fraction over the represented inputs.
    expect(bin2hex(pack('E', F::lerp(1e300,1.0,$position))))->toBe('7ae7e43c8800759c')
        ->and(bin2hex(pack('E', F::lerp(1.0,1e300,PHP_FLOAT_EPSILON/2))))->toBe('7ae7e43c8800759c')
        ->and(bin2hex(pack('E', F::lerp(-1e300,-1.0,$position))))->toBe('fae7e43c8800759c')
        ->and(F::lerp(PHP_FLOAT_MAX,PHP_FLOAT_MAX,0.9))->toBe(PHP_FLOAT_MAX)
        ->and(F::lerp(1e300,1.0,1.0))->toBe(1.0);
});

it('rounds the canonical decimal and handles subnormal and extreme precisions', function (): void {
    expect(F::round(0.1+0.2,1,RoundingMode::PositiveInfinity))->toBe(0.4)
        ->and(F::round(0.1+0.2,1,RoundingMode::HalfEven))->toBe(0.3)
        ->and(pack('E', F::round(1e-310,309)))->toBe(pack('E', 0.0))
        ->and(F::round(1e-310,309,RoundingMode::AwayFromZero))->toBe(1e-309)
        ->and(pack('E', F::round(5e-324,323,RoundingMode::HalfEven)))->toBe(pack('E', 0.0))
        ->and(F::round(5e-324,323,RoundingMode::HalfAwayFromZero))->toBe(1e-323)
        ->and(pack('E', F::round(1.0,PHP_INT_MIN,RoundingMode::TowardsZero)))->toBe(pack('E', 0.0))
        ->and(F::round(1.25,PHP_INT_MAX))->toBe(1.25)
        ->and(pack('E', F::round(-1.0,-309,RoundingMode::PositiveInfinity)))->toBe(pack('E', -0.0))
        ->and(fdiv(1.0,F::round(-0.1,0)))->toBe(-INF)
        ->and(fn () => F::round(1.0,-309,RoundingMode::AwayFromZero))->toThrow(NumberOverflowException::class)
        ->and(fn () => F::round(-1.0,PHP_INT_MIN,RoundingMode::NegativeInfinity))->toThrow(NumberOverflowException::class)
        ->and(fn () => F::round(PHP_FLOAT_MAX,-308))->toThrow(NumberOverflowException::class);
});

it('uses all eight rounding modes on exact decimal ties', function (RoundingMode $mode, float $positive, float $negative): void {
    expect(F::round(1.25,1,$mode))->toBe($positive)
        ->and(F::round(-1.25,1,$mode))->toBe($negative);
})->with([
    [RoundingMode::HalfAwayFromZero,1.3,-1.3],
    [RoundingMode::HalfTowardsZero,1.2,-1.2],
    [RoundingMode::HalfEven,1.2,-1.2],
    [RoundingMode::HalfOdd,1.3,-1.3],
    [RoundingMode::TowardsZero,1.2,-1.2],
    [RoundingMode::AwayFromZero,1.3,-1.3],
    [RoundingMode::NegativeInfinity,1.2,-1.3],
    [RoundingMode::PositiveInfinity,1.3,-1.2],
]);


it('maps near the closer endpoint without rounding away its distance', function (): void {
    $sourceMaximum = 1e300;
    $value = $sourceMaximum - 1e284;
    // Independent exact rational evaluation of the affine expression.
    expect(bin2hex(pack('E', F::map($value,0,$sourceMaximum,$sourceMaximum,1.0))))->toBe('7af0000000000000')
        ->and(pack('E', F::map(0.0,-PHP_FLOAT_MAX,PHP_FLOAT_MAX,-1,1)))->toBe(pack('E', 0.0))
        ->and(F::map(0,0,10,20,30))->toBe(20.0)
        ->and(F::map(10,0,10,20,30))->toBe(30.0)
        ->and(fdiv(1.0,F::lerp(0.0,-0.0,1.0)))->toBe(-INF)
        ->and(fdiv(1.0,F::lerp(-0.0,0.0,1.0)))->toBe(INF);
});

it('rescales subnormal interpolation fractions before they lose a representable result', function (): void {
    // All magnitudes are powers of two; these expected results are exact.
    expect(F::map(2.0 ** -200,0,2.0 ** 900,0,2.0 ** 800))->toBe(2.0 ** -300)
        ->and(F::map(5e-324,0,2.0 ** -50,0,0.5))->toBe(2.0 ** -1025)
        ->and(F::map(5e-324,0,2.0 ** -50,0,2.0 ** 1000))->toBe(2.0 ** -24)
        ->and(F::map(1.5,0,2.0 ** 1023,0,2.0 ** -52))->toBe(5e-324)
        ->and(F::map(1e-100,0,1e300,0,1e300))->toBe(1e-100)
        ->and(F::map(2.0 ** -200,0,2.0 ** 900,0,-2.0 ** 800))->toBe(-(2.0 ** -300))
        ->and(F::map(2.0 ** -200,0,2.0 ** 900,PHP_FLOAT_MAX,-PHP_FLOAT_MAX))->toBe(PHP_FLOAT_MAX);
});


it('preserves exactly representable results near the center of symmetric intervals', function (): void {
    // Each expected nonzero result follows from the ratio of powers of two.
    $source = 2.0 ** 900;
    $target = 2.0 ** 800;
    $value = 2.0 ** -100;
    expect(F::map($value,-$source,$source,-$target,$target))->toBe(2.0 ** -200)
        ->and(F::map(-$value,-$source,$source,-$target,$target))->toBe(-(2.0 ** -200))
        ->and(F::map($value,-$source,$source,$target,-$target))->toBe(-(2.0 ** -200))
        ->and(pack('E', F::map(0,-$source,$source,-$target,$target)))->toBe(pack('E', 0.0))
        ->and(F::map($value,-$source,$source,-$source,$source))->toBe($value)
        ->and(F::map(1.0,-1e300,1e299,-1e300,1e299))->toBe(1.0)
        ->and(F::map(2.0 ** 899,-$source,$source,-(2.0 ** -175),2.0 ** -175))->toBe(2.0 ** -176)
        ->and(F::map(2.0 ** -1023,-(2.0 ** -1022),2.0 ** -1022,-$target,$target))->toBe(2.0 ** 799)
        ->and(F::map(1.0,-$source,$source,-(2.0 ** -150),2.0 ** -150))->toBe(2.0 ** -1050);
});

it('uses relative error rather than a rounded subnormal allowance', function (): void {
    $smallest = 5e-324;
    expect(F::isApproximatelyEqual(0.0,$smallest,0.0,0.6))->toBeFalse()
        ->and(F::isApproximatelyEqual(0.0,$smallest,0.0,1.0))->toBeTrue()
        ->and(F::isApproximatelyEqual($smallest,2.0*$smallest,0.0,0.3))->toBeFalse()
        ->and(F::isApproximatelyEqual($smallest,2.0*$smallest,0.0,0.5))->toBeTrue()
        ->and(F::isApproximatelyEqual(0.0,$smallest,$smallest,0.0))->toBeTrue();
});

it('preserves symmetric interpolation offsets around one half', function (): void {
    $magnitude = 2.0 ** 900;
    $before = 0.5 - 2.0 ** -54;
    $after = 0.5 + 2.0 ** -53;
    expect(F::lerp(-$magnitude,$magnitude,$before))->toBe(-(2.0 ** 847))
        ->and(F::lerp(-$magnitude,$magnitude,$after))->toBe(2.0 ** 848)
        ->and(F::lerp($magnitude,-$magnitude,$after))->toBe(-(2.0 ** 848))
        ->and(pack('E', F::lerp(-$magnitude,$magnitude,0.5)))->toBe(pack('E', 0.0));
});
