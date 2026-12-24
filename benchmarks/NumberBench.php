<?php
declare(strict_types=1);

namespace Componenta\Number\Benchmarks;

use Componenta\Number\Divisor;
use Componenta\Number\IntegerMath;
use Componenta\Number\FloatMath;
use Componenta\Number\Number;
use Componenta\Number\NumberParser;
use Componenta\Number\NumericComparator;
use Componenta\Number\NumericRange;
use Componenta\Number\NumericSequence;
use Componenta\Number\Percentage;
use PhpBench\Attributes as Bench;

#[Bench\Revs(1000)]
#[Bench\Iterations(5)]
final class NumberBench
{
    private Divisor $divisor;
    private NumericRange $range;
    private NumericRange $floatRange;

    public function __construct()
    {
        $this->divisor = new Divisor('0.000125');
        $this->divisor->matches('0.000375');
        $this->range = new NumericRange('9007199254740992','9007199254740994');
        $this->floatRange = new NumericRange(-1.25,2.75);
    }

    public function benchCheckedAdd(): void { IntegerMath::add(123,456); }
    public function benchParseInteger(): void { NumberParser::parseInt('922337203685477580'); }
    public function benchParseScientific(): void { NumberParser::parseInt('1.2345e4'); }
    public function benchIntegerCompare(): void { NumericComparator::compareDecimal(123,456); }
    public function benchDecimalCompare(): void { NumericComparator::compareDecimal('9007199254740993','9007199254740992'); }
    public function benchNativeFloatCompare(): void { NumericComparator::compareDecimal(1.25,2.75); }
    public function benchNativeFloatContains(): void { $this->floatRange->contains(1.25); }
    public function benchNativeFloatClamp(): void { $this->floatRange->clamp(1.25); }
    public function benchFloatCompare(): void { NumericComparator::compareDecimal(0.1,'0.10000000000000001'); }
    public function benchPreparedDivisor(): void { $this->divisor->matches('0.000375'); }
    public function benchPreparedRange(): void { $this->range->contains('9007199254740993'); }
    public function benchPreparedClamp(): void { $this->range->clamp('9007199254740993'); }
    public function benchFloatRound(): void { FloatMath::round(1.255,2); }
    public function benchIntegerRound(): void { IntegerMath::round(1255,-2); }
    public function benchMap(): void { FloatMath::map(2.5,0,10,0,1); }
    public function benchCubeRoot(): void { FloatMath::cbrt(1e300); }
    public function benchDistance2D(): void { FloatMath::distance2D(1.0,2.0,4.0,6.0); }
    public function benchDistance3D(): void { FloatMath::distance3D(1.0,2.0,3.0,3.0,5.0,9.0); }
    #[Bench\Revs(100)]
    public function benchDistanceBoundary(): void { FloatMath::distance3D(0.0,0.0,0.0,5e-324,5e-324,5e-324); }
    public function benchLerp(): void { FloatMath::lerp(10.0,30.0,0.25); }
    public function benchCenteredMidpoint(): void { FloatMath::lerp(-1.0,1.0,0.5); }
    #[Bench\Revs(100)]
    public function benchLerpCancellation(): void { FloatMath::lerp(-1.0,2.0,1/3); }
    #[Bench\Revs(100)]
    public function benchMapCancellation(): void
    {
        FloatMath::map(1.0,-(2.0**900),2.0**901,-(2.0**800),2.0**801);
    }
    public function benchPercentage(): void { Percentage::floorOf(PHP_INT_MAX,29.5); }
    public function benchPercentageRatio(): void { Percentage::ratio(17.0,31.0); }
    public function benchIntegralPower(): void { FloatMath::power(1.25,17); }
    #[Bench\Revs(10)]
    public function benchFractionalPower(): void { FloatMath::power(1.25,0.123456789); }
    public function benchObjectArithmetic(): void { (new Number(123))->add(456); }
    public function benchIntegerSequence(): void
    {
        foreach (NumericSequence::integers(1,100) as $value) {}
    }
}
