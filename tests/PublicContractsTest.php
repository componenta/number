<?php

declare(strict_types=1);

use Componenta\Number\BaseConverter as B;
use Componenta\Number\Divisor;
use Componenta\Number\FloatMath as F;
use Componenta\Number\IntegerMath as I;
use Componenta\Number\Number;
use Componenta\Number\NumberParser as P;
use Componenta\Number\NumericComparator as C;
use Componenta\Number\NumericRange as R;
use Componenta\Number\NumericSequence as S;
use Componenta\Number\Percentage;
use Componenta\Number\Exception\InvalidNumberException;
use Componenta\Number\Exception\NumberDomainException;
use Componenta\Number\Exception\NumberDivisionByZeroException;
use Componenta\Number\Exception\NumberExceptionInterface;
use Componenta\Number\Exception\NumberOverflowException;

use function Componenta\Number\Tests\Support\decimalLexeme;
use function Componenta\Number\Tests\Support\floatResultBits;
use function Componenta\Number\Tests\Support\restoreNumericPayload;

require_once __DIR__.'/Support/ContractExpectations.php';

it('exposes strict parser variants and rejects malformed signed grammar', function (): void {
    expect(P::tryParseFloat('1e2'))->toBe(100.0)
        ->and(P::tryParseFloat('1e-10000'))->toBeNull()
        ->and(P::tryParseFloat(false))->toBeNull()
        ->and(P::tryParseFloat(-INF))->toBeNull()
        ->and(P::parseInt((float)PHP_INT_MIN))->toBe(PHP_INT_MIN)
        ->and(P::tryParseInt(INF))->toBeNull()
        ->and(P::parseInt('  +42.000e0 '))->toBe(42)
        ->and(pack('E', P::parseFloat('.0')))->toBe(pack('E', 0.0))
        ->and(P::parse('2.'))->toBe(2.0)
        ->and(P::parse('0E1000000000'))->toBe(0.0)
        ->and(pack('E', P::parse('0E1000000000')))->toBe(pack('E', 0.0));
    foreach (['+', '-', '+.', '-.', '1e+', '1e-', '1..0', '1e+2x', '1 2', "4\0", "\0".'42'] as $bad) {
        expect(P::tryParse($bad))->toBeNull()
            ->and(C::isNumeric($bad))->toBeFalse();
    }
    foreach ([" ", "\t", "\n", "\r", "\v", "\f"] as $space) {
        expect(P::parseInt($space.'42'.$space))->toBe(42)
            ->and(C::isNumeric($space.'42'.$space))->toBeTrue();
    }
    expect(fn () => B::parse('',10))->toThrow(InvalidNumberException::class)
        ->and(fn () => B::parse('+',10))->toThrow(InvalidNumberException::class)
        ->and(fn () => B::format(0,1))->toThrow(InvalidNumberException::class)
        ->and(fn () => B::format(1,1))->toThrow(InvalidNumberException::class)
        ->and(fn () => B::convert('10',2,37))->toThrow(InvalidNumberException::class)
        ->and(B::parse('+Z',36))->toBe(35)
        ->and(B::format(-35,36))->toBe('-z');
});

it('keeps native type predicates distinct from mathematical predicates', function (): void {
    $negative = new Number(-5);
    $zero = new Number(-0.0);
    expect($negative->isInteger())->toBeTrue()
        ->and($negative->isFloat())->toBeFalse()
        ->and($negative->isIntegral())->toBeTrue()
        ->and($negative->isOdd())->toBeTrue()
        ->and($negative->isEven())->toBeFalse()
        ->and($negative->isNegative())->toBeTrue()
        ->and($negative->isPositive())->toBeFalse()
        ->and($negative->sign())->toBe(-1)
        ->and($negative->abs()->value)->toBe(5)
        ->and($negative->negate()->value)->toBe(5)
        ->and($negative->toFloat())->toBe(-5.0)
        ->and($negative->compareTo(0))->toBe(-1)
        ->and($negative->compareTo(-5.0))->toBe(0)
        ->and($negative->compareTo(-6))->toBe(1)
        ->and($zero->isZero())->toBeTrue()
        ->and($zero->isFloat())->toBeTrue()
        ->and($zero->isEven())->toBeTrue()
        ->and($zero->sign())->toBe(0)
        ->and($zero->isPositive())->toBeFalse()
        ->and($zero->isNegative())->toBeFalse()
        ->and((new Number(2.0))->isPositive())->toBeTrue()
        ->and((new Number(2.5))->isIntegral())->toBeFalse()
        ->and((new Number(2.5))->ceil()->value)->toBe(3.0)
        ->and((new Number(-2.5))->floor()->value)->toBe(-3.0)
        ->and((new Number(-2.5))->abs()->value)->toBe(2.5)
        ->and((new Number(2.5))->negate()->value)->toBe(-2.5)
        ->and((new Number(5))->add(0.5)->value)->toBe(5.5)
        ->and((new Number(5))->subtract(0.5)->value)->toBe(4.5)
        ->and((new Number(5))->multiply(0.5)->value)->toBe(2.5)
        ->and((new Number(5))->remainder(2)->value)->toBe(1)
        ->and((new Number(5))->floor()->value)->toBe(5)
        ->and((new Number(5))->ceil()->value)->toBe(5)
        ->and((new Number(9))->sqrt()->value)->toBe(3.0)
        ->and((new Number(-8))->cbrt()->value)->toBe(-2.0)
        ->and((string)new Number(PHP_INT_MIN))->toBe((string)PHP_INT_MIN)
        ->and((new Number(42))->jsonSerialize())->toBe(42)
        ->and(fn () => $negative->compareTo(NAN))->toThrow(InvalidNumberException::class)
        ->and(fn () => (new Number(PHP_INT_MIN))->abs())->toThrow(NumberOverflowException::class);
});

it('rejects invalid mathematical domains through the common exception contract', function (): void {
    foreach ([
        [fn () => I::factorial(-1), NumberDomainException::class],
        [fn () => I::fibonacci(-1), NumberDomainException::class],
        [fn () => I::abs(PHP_INT_MIN), NumberOverflowException::class],
        [fn () => F::add(INF,1), InvalidNumberException::class],
        [fn () => F::subtract(-PHP_FLOAT_MAX,PHP_FLOAT_MAX), NumberOverflowException::class],
        [fn () => F::divide(1,0), NumberDivisionByZeroException::class],
        [fn () => F::remainder(1,0), NumberDivisionByZeroException::class],
        [fn () => F::lerp(0,1,-0.1), NumberDomainException::class],
        [fn () => F::map(-1,0,1,0,10), NumberDomainException::class],
        [fn () => F::map(2,0,1,0,10), NumberDomainException::class],
        [fn () => F::isApproximatelyEqual(0,0,0,-1), InvalidNumberException::class],
        [fn () => F::isApproximatelyEqual(0,0,0,1.01), InvalidNumberException::class],
        [fn () => F::round(NAN), InvalidNumberException::class],
        [fn () => F::power(1.0,INF), InvalidNumberException::class],
    ] as [$action, $type]) {
        try {
            $action();
            test()->fail('Expected a library exception: '.$type);
        } catch (NumberExceptionInterface $e) {
            expect($e::class)->toBe($type);
        }
    }
    expect(I::abs(-4))->toBe(4)
        ->and(I::abs(4))->toBe(4)
        ->and(I::checkedPower(2,0))->toBe(1)
        ->and(pack('E', F::cbrt(0.0)))->toBe(pack('E', 0.0))
        ->and(F::cbrt(8.0))->toBe(2.0)
        ->and(F::isApproximatelyEqual(1,1,0,0))->toBeTrue()
        ->and(F::isApproximatelyEqual(1.0,1.5,0.5,0))->toBeTrue()
        ->and(F::isApproximatelyEqual(1.0,1.5,0.49,0))->toBeFalse()
        ->and(F::isApproximatelyEqual(0,1,0,1))->toBeTrue();
});

it('never uses approximate divisibility to hide loss of divisor precision', function (): void {
    expect(C::isMultipleOf(42,7))->toBeTrue()
        ->and(C::isMultipleOf('0.375','0.125'))->toBeTrue()
        ->and(C::isMultipleOf('0.376','0.125'))->toBeFalse()
        ->and(C::isMultipleOf([],1))->toBeFalse()
        ->and(fn () => C::isMultipleOf(1,0))->toThrow(InvalidNumberException::class)
        ->and(C::tryCompareDecimal('bad',1))->toBeNull();
    foreach ([
        ['0.1',0.29999999999999993,true],
        ['0.1',0.3000000000001,false],
        ['0.10000000000000001',0.3,false],
        ['1e1000',1.0,false],
        ['3e-1000',1.0,false],
        ['3e-308',1e308,false],
        [3,1e20,false],
        [1,1e-16,false],
    ] as [$divisor,$value,$approximate]) {
        $d = new Divisor($divisor);
        expect($d->matches($value))->toBeFalse()
            ->and($d->matchesApproximately($value))->toBe($approximate);
    }
    expect((new Divisor('0.1'))->matches(0))->toBeTrue()
        ->and((new Divisor(-3))->matches(-6))->toBeTrue()
        ->and((new Divisor(-3))->matches(7))->toBeFalse();
});

it('checks exact interval endpoints and preserves the selected representation when clamping', function (): void {
    $open = new R(-5,5,true,false);
    $closed = new R('-5.0','5.0');
    expect($open->contains(-5))->toBeTrue()
        ->and($open->contains(5))->toBeFalse()
        ->and($open->contains(-6))->toBeFalse()
        ->and($open->contains(6))->toBeFalse()
        ->and($open->contains(0))->toBeTrue()
        ->and($open->contains('bad'))->toBeFalse()
        ->and((new R(0,0))->contains(0.0))->toBeTrue()
        ->and($closed->clamp(-6))->toBe('-5.0')
        ->and($closed->clamp(6))->toBe('5.0')
        ->and($closed->clamp(-5))->toBe(-5)
        ->and($closed->clamp('05.0'))->toBe('05.0')
        ->and(fn () => $open->clamp(6))->toThrow(InvalidNumberException::class)
        ->and(fn () => $closed->clamp(INF))->toThrow(InvalidNumberException::class)
        ->and(fn () => new R(NAN,1))->toThrow(InvalidNumberException::class)
        ->and(fn () => new R(0,'bad'))->toThrow(InvalidNumberException::class);
});

it('terminates native and floating sequences at either end without overshooting', function (): void {
    expect(iterator_to_array(S::integers(3,3,-1)))->toBe([3])
        ->and(iterator_to_array(S::floats(1,0,-0.25)))->toBe([1.0,0.75,0.5,0.25,0.0])
        ->and(iterator_to_array(S::floats(1,1,-1)))->toBe([1.0])
        ->and(iterator_to_array(S::floats(PHP_FLOAT_MAX/2,PHP_FLOAT_MAX,PHP_FLOAT_MAX)))->toBe([PHP_FLOAT_MAX/2])
        ->and(iterator_to_array(S::floats(-PHP_FLOAT_MAX/2,-PHP_FLOAT_MAX,-PHP_FLOAT_MAX)))->toBe([-PHP_FLOAT_MAX/2])
        ->and(fn () => S::integers(0,1,0))->toThrow(InvalidNumberException::class)
        ->and(fn () => S::floats(NAN,1,1))->toThrow(InvalidNumberException::class)
        ->and(fn () => S::floats(0,1,INF))->toThrow(InvalidNumberException::class);
    $descending = S::floats(-1e20,-2e20,-1)->getIterator();
    expect($descending->current())->toBe(-1e20)
        ->and(fn () => $descending->next())->toThrow(NumberDomainException::class);
});

it('validates deserialized data instead of trusting private cache or typed state', function (): void {
    foreach ([
        [Number::class, []], [Number::class, ['42']], [Number::class,[NAN]], [Number::class,['value'=>42]],
        [Divisor::class, []], [Divisor::class, [0,4096]], [Divisor::class, [1,2,3]], [Divisor::class, [1,'2']], [Divisor::class, ['bad',4096]],
        [R::class, [2,1,true,true]], [R::class, [0,1,1,true]], [R::class, [0,1,true,1]],
        [R::class, [0,NAN,true,true]], [R::class, [0,1,true]], [R::class, ['bad',1,true,true]],
        [S::class, [0,1,0]], [S::class, [0,1,1.0]], [S::class, [0.0,1.0,1]],
        [S::class, [0.0,1.0,NAN]], [S::class, [0,1]], [S::class, ['a'=>0,1,1]],
    ] as [$class,$data]) {
        expect(fn () => restoreNumericPayload($class, $data))->toThrow(InvalidNumberException::class);
    }
});

it('computes percentage floors at native boundaries with exact decimal expectations', function (): void {
    $expected = PHP_INT_SIZE === 8
        ? [2720894750872158863,2720894750872158494,9]
        : [633507675,633507675,0];
    expect(Percentage::floorOf(PHP_INT_MAX,29.5))->toBe($expected[0])
        ->and(Percentage::floorOf(PHP_INT_MAX,29.499999999999996))->toBe($expected[1])
        ->and(Percentage::floorOf(PHP_INT_MAX,1e-16))->toBe($expected[2])
        ->and(Percentage::floorOf(0,50.0))->toBe(0)
        ->and(Percentage::floorOf(123,33))->toBe(40)
        ->and(Percentage::floorOf(123,33.3))->toBe(40)
        ->and(Percentage::of(1000,-100))->toBe(-1000.0)
        ->and(Percentage::of(50,200))->toBe(100.0)
        ->and(Percentage::of(200,50))->toBe(100.0)
        ->and(Percentage::ratio(-25,100))->toBe(-25.0)
        ->and(fn () => Percentage::floorOf(10,-1))->toThrow(InvalidNumberException::class)
        ->and(fn () => Percentage::floorOf(10,INF))->toThrow(InvalidNumberException::class);
});


it('clamps native integers at both limits and mixed decimal bounds without changing representations', function (): void {
    $native = new R(-3,3);
    expect($native->clamp(-4))->toBe(-3)
        ->and($native->clamp(4))->toBe(3)
        ->and($native->clamp(2))->toBe(2)
        ->and($native->clamp('2.0'))->toBe('2.0')
        ->and($native->clamp('4.0'))->toBe(3)
        ->and((new R('0.1000000000000000000001','0.1000000000000000000003'))->clamp('0.1000000000000000000002'))->toBe('0.1000000000000000000002')
        ->and((new R('1e999','2e999'))->clamp('3e999'))->toBe('2e999');
});


it('preserves floating-point object fields bit-for-bit under low serialization precision', function (): void {
    $previous = ini_get('serialize_precision');
    try {
        foreach (['-1','3','0','17'] as $precision) {
            ini_set('serialize_precision',$precision);
            foreach ([-0.0,0.0,1.23456789,-1.23456789,5e-324,PHP_FLOAT_MIN,PHP_FLOAT_MAX] as $value) {
                $copy = unserialize(serialize(new Number($value)), ['allowed_classes'=>[Number::class]]);
                expect($copy->isFloat())->toBeTrue()
                    ->and(hex2bin(floatResultBits($copy->value)))->toBe(pack('E',$value))
                    ->and(pack('E',(float)(string)new Number($value)))->toBe(pack('E',$value));
            }
            $range = unserialize(serialize(new R(1.2345678,1.234568,false,false)), ['allowed_classes'=>[R::class]]);
            expect(hex2bin(floatResultBits($range->minimum)))->toBe(pack('E',1.2345678))
                ->and(hex2bin(floatResultBits($range->maximum)))->toBe(pack('E',1.234568))
                ->and($range->contains(1.2345679))->toBeTrue()
                ->and($range->contains(1.2345678))->toBeFalse();

            $divisor = new Divisor(0.123456789);
            $divisor->matches('0.246913578');
            $copy = unserialize(serialize($divisor), ['allowed_classes'=>[Divisor::class]]);
            expect(hex2bin(floatResultBits($copy->divisor)))->toBe(pack('E',0.123456789))
                ->and($copy->matches('0.246913578'))->toBeTrue()
                ->and($copy->matches('0.246'))->toBeFalse();

            $sequence = S::floats(-0.0,0.4,0.0123456789);
            $copy = unserialize(serialize($sequence), ['allowed_classes'=>[S::class]]);
            expect(hex2bin(floatResultBits($copy->start)))->toBe(pack('E',-0.0))
                ->and(hex2bin(floatResultBits($copy->end)))->toBe(pack('E',0.4))
                ->and(hex2bin(floatResultBits($copy->step)))->toBe(pack('E',0.0123456789))
                ->and(iterator_to_array($copy))->toBe(iterator_to_array($sequence))
                ->and(ini_get('serialize_precision'))->toBe($precision);
        }
    } finally {
        ini_set('serialize_precision',(string)$previous);
    }
});

it('requires lossless floating-point state and restores integer and decimal string fields', function (): void {
    foreach ([
        1.25,
        ['float'=>'7ff0000000000000'], // infinity
        ['float'=>'fff0000000000000'], // negative infinity
        ['float'=>'7ff8000000000001'], // NaN
        ['float'=>'zzzzzzzzzzzzzzzz'],
        ['float'=>'000000000000000'],
        ['float'=>'00000000000000000'],
        ['float'=>1],
        ['float'=>[]],
        ['float'=>'3ff0000000000000','extra'=>true],
        ['number'=>'3ff0000000000000'],
        [],
        new stdClass(),
    ] as $encoded) {
        expect(fn () => restoreNumericPayload(Number::class, [$encoded]))->toThrow(InvalidNumberException::class);
    }
    $number = restoreNumericPayload(Number::class, [['float'=>'3ff4000000000000']]);
    expect($number->value)->toBe(1.25);

    $divisor = restoreNumericPayload(Divisor::class, ['0.125', 4096]);
    expect($divisor->matches('0.375'))->toBeTrue();

    $range = restoreNumericPayload(R::class, [1,2,true,false]);
    expect($range->contains(1))->toBeTrue()->and($range->contains(2))->toBeFalse();

    $sequence = restoreNumericPayload(S::class, [1,3,1]);
    expect(iterator_to_array($sequence))->toBe([1,2,3]);
});


it('uses equivalent native float ordering without changing mixed decimal semantics', function (): void {
    $values = [-PHP_FLOAT_MAX,-2.0**100,-1.5,-PHP_FLOAT_MIN,-5e-324,-0.0,0.0,5e-324,PHP_FLOAT_MIN,1.5,2.0**100,PHP_FLOAT_MAX];
    foreach ($values as $i => $left) {
        foreach ($values as $j => $right) {
            // Values are ordered by their mathematical value; signed zero is equal.
            $expected = $left == 0.0 && $right == 0.0 ? 0 : ($i <=> $j);
            expect(C::compareDecimal($left,$right))->toBe($expected);
        }
    }
    foreach ([NAN,INF,-INF] as $invalid) {
        expect(C::tryCompareDecimal($invalid,1.0))->toBeNull()
            ->and(C::tryCompareDecimal(1.0,$invalid))->toBeNull()
            ->and(fn () => C::compareDecimal(1.0,$invalid))->toThrow(InvalidNumberException::class);
    }
    // These mixed operands must retain the exact decimal comparison path.
    expect(C::compareDecimal(0.1,'0.10000000000000001'))->toBe(-1)
        ->and(C::compareDecimal(9007199254740992.0,'9007199254740993'))->toBe(-1)
        ->and(C::compareDecimal(0.3,0.1+0.2))->toBe(-1)
        ->and(C::compareDecimal(1.0,1))->toBe(0);
});

it('checks finite float bounds natively but retains decimal string ordering and signed zero', function (): void {
    $range = new R(-0.0,0.3);
    $open = new R(-0.0,0.3,false,false);
    expect($range->contains(0.0))->toBeTrue()
        ->and($range->contains(0.3))->toBeTrue()
        ->and($range->contains(0.1+0.2))->toBeFalse()
        ->and($range->contains('0.30000000000000001'))->toBeFalse()
        ->and($range->contains(NAN))->toBeFalse()
        ->and($range->contains(INF))->toBeFalse()
        ->and($open->contains(0.0))->toBeFalse()
        ->and($open->contains(0.3))->toBeFalse()
        ->and($open->contains(5e-324))->toBeTrue()
        ->and(pack('E',$range->clamp(-1.0)))->toBe(pack('E',-0.0))
        ->and(pack('E',$range->clamp(0.0)))->toBe(pack('E',0.0))
        ->and($range->clamp(1.0))->toBe(0.3)
        ->and($range->clamp('0.25'))->toBe('0.25')
        ->and(fn () => $range->clamp(NAN))->toThrow(InvalidNumberException::class);
});

it('round-trips independently known short decimals at asymmetric binary rounding boundaries', function (): void {
    // Python repr supplies the independent shortest decimal values.
    $vectors = [
        [-1017,'7.120236347223045e-307'],
        [-1007,'7.291122019556398e-304'],
        [-957,'8.209073602596753e-289'],
        [-921,'5.641232424577593e-278'],
        [-808,'5.858190679279809e-244'],
        [-791,'7.678447687145631e-239'],
        [-788,'6.142758149716505e-238'],
        [-778,'6.290184345309701e-235'],
        [-705,'5.940911144672375e-213'],
        [-695,'6.083493012144512e-210'],
        [-662,'5.225680706521042e-200'],
        [-652,'5.351097043477547e-197'],
        [1023,'8.98846567431158e+307'],
        [-1022,'2.2250738585072014e-308'],
        [-1074,'5e-324'],
    ];
    $previous = ini_get('serialize_precision');
    try {
        foreach (['-1','3','17'] as $precision) {
            ini_set('serialize_precision',$precision);
            foreach ($vectors as [$exponent,$decimal]) {
                foreach ([1,-1] as $sign) {
                    $value = $sign * 2.0 ** $exponent;
                    $expected = $sign < 0 ? '-'.$decimal : $decimal;
                    $rendered = (string)new Number($value);
                    expect(pack('E',(float)$rendered))->toBe(pack('E',$value))
                        ->and(decimalLexeme($rendered))->toBe(decimalLexeme($expected))
                        ->and(C::compareDecimal($value,$expected))->toBe(0);
                }
            }
            expect(ini_get('serialize_precision'))->toBe($precision);
        }
    } finally {
        ini_set('serialize_precision',(string)$previous);
    }
});
