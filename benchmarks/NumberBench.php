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

    public function benchCheckedAdd(): void { IntegerMath::checkedAdd(123,456); }
    public function benchParseInteger(): void { NumberParser::parseInt('922337203685477580'); }
    public function benchParseScientific(): void { NumberParser::parseInt('1.2345e4'); }
    public function benchIntegerCompare(): void { NumericComparator::compare(123,456); }
    public function benchDecimalCompare(): void { NumericComparator::compare('9007199254740993','9007199254740992'); }
    public function benchNativeFloatCompare(): void { NumericComparator::compare(1.25,2.75); }
    public function benchNativeFloatContains(): void { $this->floatRange->contains(1.25); }
    public function benchNativeFloatClamp(): void { $this->floatRange->clamp(1.25); }
    public function benchFloatCompare(): void { NumericComparator::compare(0.1,'0.10000000000000001'); }
    public function benchPreparedDivisor(): void { $this->divisor->matches('0.000375'); }
    public function benchPreparedRange(): void { $this->range->contains('9007199254740993'); }
    public function benchPreparedClamp(): void { $this->range->clamp('9007199254740993'); }
    public function benchFloatRound(): void { FloatMath::round(1.255,2); }
    public function benchIntegerRound(): void { IntegerMath::round(1255,-2); }
    public function benchMap(): void { FloatMath::map(2.5,0,10,0,1); }
    public function benchPercentage(): void { Percentage::floorOf(PHP_INT_MAX,29.5); }
    public function benchObjectArithmetic(): void { (new Number(123))->add(456); }
    public function benchIntegerSequence(): void
    {
        foreach (NumericSequence::integers(1,100) as $value) {}
    }
}
