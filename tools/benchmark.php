<?php
declare(strict_types=1);

require __DIR__.'/bootstrap.php';

use Componenta\Number\Divisor;
use Componenta\Number\IntegerMath;
use Componenta\Number\FloatMath;
use Componenta\Number\Number;
use Componenta\Number\NumberParser;
use Componenta\Number\NumericComparator;
use Componenta\Number\NumericRange;
use Componenta\Number\Percentage;
use Componenta\Number\NumericSequence;

$iterations = isset($argv[1]) ? filter_var($argv[1], FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>10000000]]) : 20000;
if ($iterations === false) {
    fwrite(STDERR, "Usage: php tools/benchmark.php [iterations:1..10000000]\n");
    exit(2);
}
$divisor = new Divisor('0.000125');
$divisor->matches('0.000375');
$range = new NumericRange('9007199254740992','9007199254740994');
$floatRange = new NumericRange(-1.25,2.75);
$subjects = [
    'native integer add (non-equivalent baseline)' => static fn (int $i) => $i + 456,
    'checked integer add' => static fn (int $i) => IntegerMath::add($i,456),
    'parse decimal integer' => static fn () => NumberParser::parseInt('922337203685477580'),
    'parse integral scientific notation' => static fn () => NumberParser::parseInt('1.2345e4'),
    'compare native integers' => static fn (int $i) => NumericComparator::compareDecimal($i,456),
    'compare exact decimal strings' => static fn () => NumericComparator::compareDecimal('9007199254740993','9007199254740992'),
    'compare finite native floats' => static fn (int $i) => NumericComparator::compareDecimal((float)(($i % 1000)/100),2.5),
    'native float range membership' => static fn (int $i) => $floatRange->contains((float)(($i % 1000)/100)),
    'native float range clamp' => static fn (int $i) => $floatRange->clamp((float)(($i % 1000)/100)),
    'compare float and decimal string' => static fn () => NumericComparator::compareDecimal(0.1,'0.10000000000000001'),
    'prepared decimal divisibility' => static fn () => $divisor->matches('0.000375'),
    'prepared decimal range' => static fn () => $range->contains('9007199254740993'),
    'prepared exact decimal clamp' => static fn () => $range->clamp('9007199254740993'),
    'canonical decimal float rounding' => static fn () => FloatMath::round(1.255,2),
    'integer decimal rounding' => static fn () => IntegerMath::round(1255,-2),
    'map finite interval' => static fn () => FloatMath::map(2.5,0,10,0,1),
    'lerp normal' => static fn () => FloatMath::lerp(10.0,30.0,0.25),
    'lerp centered midpoint' => static fn () => FloatMath::lerp(-1.0,1.0,0.5),
    'lerp cancellation fallback' => static fn () => FloatMath::lerp(-1.0,2.0,1/3),
    'floor percentage at native maximum' => static fn () => Percentage::floorOf(PHP_INT_MAX,29.5),
    'value-object arithmetic' => static fn (int $i) => (new Number($i))->add(456)->value,
    'iterate 100 integers' => static function (): int {
        $sum = 0;
        foreach (NumericSequence::integers(1,100) as $value) {
            $sum += $value;
        }
        return $sum;
    },
];
printf("PHP %s; %d-bit; JIT=%s; serialize_precision=%s; n=%d; 7 samples; median ns/op\n",
    PHP_VERSION, PHP_INT_SIZE*8, ini_get('opcache.jit') ?: 'off', ini_get('serialize_precision'), $iterations);
foreach ($subjects as $name => $subject) {
    for ($i=0;$i<min($iterations,2000);++$i) {
        $subject($i);
    }
    $samples=[];
    for ($sample=0;$sample<7;++$sample) {
        $start=hrtime(true);
        for ($i=0;$i<$iterations;++$i) {
            $result=$subject($i);
        }
        $samples[]=(hrtime(true)-$start)/$iterations;
    }
    sort($samples,SORT_NUMERIC);
    printf("%-44s %12.1f ns/op (min %.1f, max %.1f)\n",$name,$samples[3],$samples[0],$samples[6]);
}
