<?php
declare(strict_types=1);

require __DIR__.'/bootstrap.php';

use Componenta\Number\IntegerMath as I;
use Componenta\Number\NumericComparator as N;
use Componenta\Number\Divisor;
use Componenta\Number\NumberParser as P;
use Componenta\Number\NumericRange;
use Componenta\Number\NumericSequence;
use Componenta\Number\Number;
use Componenta\Number\BaseConverter as B;
use Componenta\Number\FloatMath as F;
use Componenta\Number\Percentage;
use Componenta\Number\Exception\NumberOverflowException;
use Componenta\Number\Exception\NumberDivisionByZeroException;
use Componenta\Number\Exception\NumberDomainException;

set_error_handler(static function (int $severity,string $message,string $file,int $line): never {
    throw new ErrorException($message,0,$severity,$file,$line);
});
$checks=0;
function check(mixed $actual,mixed $expected,string $context): void {
    global $checks;
    if ($actual !== $expected) {
        throw new RuntimeException($context.': expected '.var_export($expected,true).', got '.var_export($actual,true));
    }
    ++$checks;
}
function throws(callable $action,string $exception,string $context): void {
    try { $action(); } catch (Throwable $error) {
        check(get_class($error),$exception,$context);
        return;
    }
    throw new RuntimeException($context.': expected '.$exception);
}
$fixture=static fn (string $name): array => json_decode(file_get_contents(__DIR__.'/../tests/Fixtures/'.$name.'.json'),true,flags:JSON_THROW_ON_ERROR);
foreach ($fixture('divisibility-limbs-oracle') as [$value,$divisor,$expected,$label]) {
    $prepared=new Divisor($divisor);
    check($prepared->matches($value),$expected,$label);
    check($prepared->matches($value),$expected,$label.' prepared');
}
$nativeBoundaries=$fixture('native-boundary-oracle')[PHP_INT_SIZE*8];
foreach ($nativeBoundaries['comparison'] as [$integer,$bits,$expected]) {
    $integer=(int)$integer;
    $floating=unpack('Evalue',hex2bin($bits))['value'];
    check(N::compareNative($integer,$floating),$expected,'native boundary order');
    check(N::compareNative($floating,$integer),-$expected,'native reverse boundary order');
}
foreach ($nativeBoundaries['percentage'] as [$count,$rate,$expected]) {
    check(Percentage::floorOf((int)$count,(float)$rate),(int)$expected,'percentage floor boundary');
}
$decimal=$fixture('exact-numeric-vectors');
foreach ($decimal['compare'] as [$a,$b,$expected]) {
    check(N::compareDecimal($a,$b),$expected,"compare $a $b");
    check(N::compareDecimal($b,$a),-$expected,"reverse compare $a $b");
}
foreach ($decimal['multiple'] as [$a,$b,$expected]) {
    $d=new Divisor($b);
    check($d->matches($a),$expected,"divisor $a $b");
    check($d->matches($a),$expected,"prepared divisor $a $b");
}
foreach ($decimal['parity'] as [$a,$even,$odd]) {
    check(N::isEven($a),$even,"even $a");
    check(N::isOdd($a),$odd,"odd $a");
    check(N::isIntegral($a),$even||$odd,"integral $a");
}
$integer=$fixture('integer-oracle');
foreach ($integer['widths'][(string)(PHP_INT_SIZE*8)] as $row) {
    [$a,$b]=[(int)$row[0],(int)$row[1]];
    foreach (['add'=>2,'subtract'=>3,'multiply'=>4,'saturatingAdd'=>5,'saturatingSubtract'=>6,'saturatingMultiply'=>7,'divide'=>8,'floorDiv'=>9,'ceilDiv'=>10,'remainder'=>11,'modulo'=>12] as $method=>$index) {
        $op=static fn () => I::$method($a,$b);
        $context="$method($a,$b)";
        if ($row[$index]===null) {
            throws($op,$b===0&&$index>=8?NumberDivisionByZeroException::class:NumberOverflowException::class,$context);
        } else {
            check($op(),(int)$row[$index],$context);
        }
    }
}
foreach (range(2,36) as $base) {
    foreach ([PHP_INT_MIN,PHP_INT_MAX,-129,-1,0,1,129] as $value) {
        check(B::parse(B::format($value,$base),$base),$value,"radix $base: $value");
    }
}
foreach ([['0755',755],['-0009',-9],['1e2',100.0],['1.5',1.5],['0e-999999999',0.0]] as [$input,$value]) {
    check(P::parse($input),$value,"parse $input");
}
foreach ([null,true,false,[],NAN,INF,-INF,'','42x','0x10',"42\0",'1e','1e999999999','1e-999999999'] as $bad) {
    check(P::tryParse($bad),null,'invalid parse');
}
foreach ([[PHP_INT_MAX,(string)PHP_INT_MAX.'.0'],[PHP_INT_MIN,(string)PHP_INT_MIN.'0e-1'],[125,'1.2500e2'],[0,'-0e999999999999999999999']] as [$value,$input]) {
    check(P::parseInt($input),$value,"parseInt $input");
}
check(P::tryParseInt('1e-99999999999999999'),null,'nonintegral exponent');
check(P::tryParseInt('1e99999999999999999'),null,'integral exponent overflow');
check(P::tryParseInt((float)PHP_INT_MAX+1.0),null,'upper float boundary');
check(I::checkedPower(-2,PHP_INT_SIZE*8-1),PHP_INT_MIN,'integer power minimum');
throws(fn()=>I::checkedPower(2,PHP_INT_SIZE*8-1),NumberOverflowException::class,'power overflow');
check(I::round(25,-1,RoundingMode::HalfEven),20,'half even');
check(I::round(-15,-1,RoundingMode::HalfTowardsZero),-10,'half toward zero');
check(I::round(50,-2,RoundingMode::HalfOdd),100,'half odd zero');
check(I::round(1,PHP_INT_MIN),0,'huge precision');
throws(fn()=>I::round(PHP_INT_MAX,-1,RoundingMode::PositiveInfinity),NumberOverflowException::class,'round overflow');
check((new Number(12))->add(2)->multiply(3)->subtract(4)->value,38,'number arithmetic');
check(N::compareNative(PHP_INT_MIN,(float)PHP_INT_MIN),0,'native minimum ordering');
check(N::compareNative(PHP_INT_MAX,-(float)PHP_INT_MIN),-1,'native exclusive maximum ordering');
check(N::compareNative(0,-5e-324),1,'native negative subnormal ordering');
check(N::compareNative(-1,-1.5),1,'native fractional ordering');
check(N::tryCompareNative('1',1),null,'native comparison rejects strings');
check(N::compareDecimal(0.3,'0.3'),0,'explicit decimal ordering');
if (PHP_INT_SIZE === 8) {
    $represented = 1000000000000000100.0;
    $integer = (int)'1000000000000000128';
    check((new Number($represented))->equals($integer),true,'native object equality');
    check(N::compareNative($represented,$integer-1),1,'native adjacent integer ordering');
    check(N::compareNative($represented,$integer+1),-1,'native adjacent integer reverse ordering');
}
check((new Number(5.5))->remainder(2)->value,1.5,'fraction remainder');
check(F::cbrt(-8),-2.0,'negative cube root');
check(bin2hex(pack('E',F::distance2D(0.0,0.0,6000000000000003.0,8000000000000004.0))),'4341c37937e08002','distance midpoint round down');
check(bin2hex(pack('E',F::distance2D(0.0,0.0,6000000000000009.0,8000000000000012.0))),'4341c37937e08008','distance midpoint round up');
check(bin2hex(pack('E',F::distance3D(0.0,0.0,0.0,4000000000000001.0,8000000000000002.0,8000000000000002.0))),'434550f7dca70002','3d distance midpoint round up');
check(bin2hex(pack('E',F::distance3D(0.0,0.0,0.0,4000000000000003.0,8000000000000006.0,8000000000000006.0))),'434550f7dca70004','3d distance midpoint round down');
check(bin2hex(pack('E',F::power(1.25,-1.5))),'3fe6e5b7d16657e1','reciprocal half power grid');
check(bin2hex(pack('E',(new Number(-0.25))->trunc()->value)), '8000000000000000','truncation negative zero');
if (PHP_INT_SIZE === 8) {
    $largeNegative = new Number((int)'-9007199254740993');
    throws(fn()=>$largeNegative->sqrt(),NumberDomainException::class,'negative lossy integer root domain');
    check(bin2hex(pack('E',$largeNegative->power(-2)->value)), '394ffffffffffffe','lossy base negative even exponent');
    check(bin2hex(pack('E',$largeNegative->power(-21)->value)), '8000000000000000','lossy base odd underflow');
    check(bin2hex(pack('E',$largeNegative->power(-22)->value)), '0000000000000000','lossy base even underflow');
}
check(F::lerp(-PHP_FLOAT_MAX,PHP_FLOAT_MAX,0.5),0.0,'bounded lerp');
check(F::map(0,-PHP_FLOAT_MAX,PHP_FLOAT_MAX,0,100),50.0,'bounded map');
check(pack('E',F::map(5e-324,-PHP_FLOAT_MAX,PHP_FLOAT_MAX,-0.0,0.0)),pack('E',0.0),'exact positive signed-zero midpoint selection');
check(pack('E',F::map(-5e-324,-PHP_FLOAT_MAX,PHP_FLOAT_MAX,-0.0,0.0)),pack('E',-0.0),'exact negative signed-zero midpoint selection');
check(pack('E',F::map(0.0,-PHP_FLOAT_MAX,PHP_FLOAT_MAX,-0.0,0.0)),pack('E',-0.0),'exact signed-zero midpoint tie');
check(F::isApproximatelyEqual(F::distance2D(0,0,3e200,4e200),5e200),true,'stable distance');
check(Percentage::floorOf(1000,2.9),29,'percentage exact');
check(Percentage::floorOf(1000,2.8999999999999995),28,'percentage lower neighbor');
check(Percentage::floorOf(PHP_INT_MAX,100),PHP_INT_MAX,'percentage max');
check(Percentage::of(PHP_FLOAT_MAX,100),PHP_FLOAT_MAX,'percentage finite max');
check((new NumericRange('9007199254740992','9007199254740994',false))->contains('9007199254740993'),true,'exact interval');
check(iterator_to_array(NumericSequence::integers(PHP_INT_MAX-1,PHP_INT_MAX,2)),[PHP_INT_MAX-1],'sequence overflow');
check(iterator_to_array(NumericSequence::floats(0,1,0.25)),[0.0,0.25,0.5,0.75,1.0],'float sequence');
check(iterator_to_array(NumericSequence::floats(0,1,0.1)),[0.0,0.1,0.2,0.30000000000000004,0.4,0.5,0.6000000000000001,0.7000000000000001,0.8,0.9,1.0],'single-round indexed progression');
check(iterator_to_array(NumericSequence::floats(1,0,-0.1)),[1.0,0.9,0.8,0.7,0.6,0.5,0.39999999999999997,0.29999999999999993,0.19999999999999996,0.09999999999999995],'represented descending progression');
check(iterator_to_array(NumericSequence::floats(-PHP_FLOAT_MAX,PHP_FLOAT_MAX,PHP_FLOAT_MAX)),[-PHP_FLOAT_MAX,0.0,PHP_FLOAT_MAX],'progression avoids intermediate overflow');
$s=NumericSequence::floats(1e20,2e20,1)->getIterator();
check($s->current(),1e20,'float initial');
throws(fn()=>$s->next(),NumberDomainException::class,'stagnating step');
check(unserialize(serialize(new Number(1.25)))->value,1.25,'number serialization');
check(unserialize(serialize(new NumericRange(1,2)))->contains(2),true,'range serialization');
check(unserialize(serialize(new Divisor('0.125')))->matches('0.375'),true,'divisor serialization');
check((new Divisor(3,4))->matches(' 12 '),true,'divisor limit inclusive');
throws(fn()=>(new Divisor(3,4))->matches('00012'),\Componenta\Number\Exception\NumberResourceLimitException::class,'divisor candidate budget');
throws(fn()=>new Divisor('00003',4),\Componenta\Number\Exception\NumberResourceLimitException::class,'divisor configuration budget');
check(N::isMultipleOf('00012',3,null),true,'explicit trusted unlimited divisor');
check(iterator_to_array(unserialize(serialize(NumericSequence::integers(1,3)))),[1,2,3],'sequence serialization');
$places=strlen((string) PHP_INT_MAX)-1;
$step=(int) ('1'.str_repeat('0',$places));
check(I::round(-42,-5,RoundingMode::AwayFromZero),-100000,'round to larger negative step');
check(I::round(42,-5,RoundingMode::PositiveInfinity),100000,'round to larger positive step');
check(I::round(1,-$places,RoundingMode::AwayFromZero),$step,'largest representable step');
check(I::round(-1,-$places,RoundingMode::AwayFromZero),-$step,'largest representable negative step');
check(I::round(1,-$places-1,RoundingMode::HalfEven),0,'round beyond native range to zero');
throws(fn()=>I::round(1,-$places-1,RoundingMode::AwayFromZero),NumberOverflowException::class,'unrepresentable step');
check(F::power(-1.0,PHP_INT_MAX),-1.0,'odd exponent parity');
check(F::power(-1.0,PHP_INT_MIN),1.0,'even exponent parity');
check((new Number(-1))->power(-PHP_INT_MAX)->value,-1.0,'negative integer exponent');
check(fdiv(1.0,F::power(-0.0,3)),-INF,'signed zero power');
check(F::isApproximatelyEqual(F::lerp(1e300,1.0,1.0-PHP_FLOAT_EPSILON/2),1.1102230246251566e284,0,1e-15),true,'near-end interpolation');
check(F::round(0.1+0.2,1,RoundingMode::PositiveInfinity),0.4,'canonical decimal upward rounding');
check(F::round(1e-310,309),0.0,'subnormal rounding');
check(F::round(1e-310,309,RoundingMode::AwayFromZero),1e-309,'subnormal directed rounding');
check(F::round(5e-324,323,RoundingMode::HalfEven),0.0,'minimum subnormal half-even');
check(F::round(5e-324,323,RoundingMode::HalfAwayFromZero),1e-323,'minimum subnormal half-away');
check(F::round(1.25,PHP_INT_MAX),1.25,'extreme fine precision');
throws(fn()=>F::round(1.0,-309,RoundingMode::AwayFromZero),NumberOverflowException::class,'float rounding overflow');
throws(fn()=>F::round(PHP_FLOAT_MAX,-308),NumberOverflowException::class,'max float rounds outside range');
// Run the extended independent decimal and native-width oracles without
// Composer as well. This is the same committed data consumed by Pest.
$extended = $fixture('extended-numeric-oracle');
foreach ($extended['decimal'] as [$a,$b,$order,$divisible,$parity,$int32,$int64]) {
    $expected = PHP_INT_SIZE === 8 ? $int64 : $int32;
    $divisor = new Divisor($b);
    check(N::compareDecimal($a,$b),$order,'extended decimal ordering');
    check(N::compareDecimal($b,$a),-$order,'extended reverse decimal ordering');
    check($divisor->matches($a),$divisible,'extended divisibility');
    check($divisor->matches($a),$divisible,'extended prepared divisibility');
    check(N::isIntegral($a),$parity !== null,'extended integrality');
    check(N::isEven($a),$parity === 0,'extended parity even');
    check(N::isOdd($a),$parity === 1,'extended parity odd');
    check(P::tryParseInt($a),$expected === null ? null : (int)$expected,'extended integer parsing');
}
foreach ($extended['rounding'][PHP_INT_SIZE*8] as [$value,$precision,$mode,$expected]) {
    $operation = static fn () => I::round((int)$value,$precision,constant('RoundingMode::'.$mode));
    if ($expected === null) {
        throws($operation,NumberOverflowException::class,'extended integer rounding overflow');
    } else {
        check($operation(),(int)$expected,'extended integer rounding');
    }
}
foreach ($extended['percentage'][PHP_INT_SIZE*8] as [$count,$percentage,$expected]) {
    check(Percentage::floorOf((int)$count,(float)$percentage),(int)$expected,'extended percentage floor');
}
// Independent expected digit strings and checked mathematical results.
$nativeContracts = $fixture('native-contract-oracle')[PHP_INT_SIZE * 8];
foreach ($nativeContracts['radix'] as [$radix,$target,$number,$canonical,$input,$converted,$expected]) {
    if ($expected === null) {
        throws(fn()=>B::parse($input,$radix),NumberOverflowException::class,'native radix overflow');
        throws(fn()=>B::convert($input,$radix,$target),NumberOverflowException::class,'native radix conversion overflow');
        continue;
    }
    check(B::format((int)$number,$radix),$canonical,'native radix formatting');
    check(B::parse($canonical,$radix),(int)$number,'native canonical radix parsing');
    check(B::parse($input,$radix),(int)$number,'native alternate radix parsing');
    check(B::convert($input,$radix,$target),$converted,'native radix conversion');
}
foreach ($nativeContracts['arithmetic'] as [$a,$b,$gcd,$lcm]) {
    foreach (['gcd'=>$gcd,'lcm'=>$lcm] as $method=>$expected) {
        $operation = static fn()=>I::$method((int)$a,(int)$b);
        if ($expected === null) {
            throws($operation,NumberOverflowException::class,'native arithmetic overflow');
        } else {
            check($operation(),(int)$expected,'native arithmetic result');
        }
    }
}
foreach ($nativeContracts['powers'] as [$value,$exponent,$expected]) {
    $operation=static fn()=>I::checkedPower((int)$value,$exponent);
    if ($expected === null) {
        throws($operation,NumberOverflowException::class,'native power overflow');
    } else {
        check($operation(),(int)$expected,'native power result');
    }
}
foreach ($nativeContracts['sequences'] as [$index,$factorial,$fibonacci]) {
    foreach (['factorial'=>$factorial,'fibonacci'=>$fibonacci] as $method=>$expected) {
        $operation=static fn()=>I::$method($index);
        if ($expected === null) {
            throws($operation,NumberOverflowException::class,'native sequence overflow');
        } else {
            check($operation(),(int)$expected,'native sequence result');
        }
    }
}
printf("PHP %s (%d-bit): %d independent checks passed.\n",PHP_VERSION,PHP_INT_SIZE*8,$checks);
