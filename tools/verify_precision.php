<?php

declare(strict_types=1);

require __DIR__.'/bootstrap.php';
require_once __DIR__.'/../tests/Support/ContractExpectations.php';

use Componenta\Number\Number;
use Componenta\Number\NumberParser;
use Componenta\Number\NumericComparator;
use function Componenta\Number\Tests\Support\decimalLexeme;

/**
 * Step through adjacent positive binary64 bit patterns without native
 * 64-bit integer casts, so the same test executes on 32-bit PHP.
 */
function adjacentMagnitude(string $bytes, int $offset): ?float
{
    $direction = $offset < 0 ? -1 : 1;
    for ($step = 0; $step < abs($offset); ++$step) {
        $carry = $direction;
        for ($i = 7; $i >= 0 && $carry !== 0; --$i) {
            $digit = ord($bytes[$i]) + $carry;
            $bytes[$i] = chr($digit & 255);
            $carry = $digit < 0 ? -1 : ($digit > 255 ? 1 : 0);
        }
        if ($carry !== 0 || (ord($bytes[0]) & 128) !== 0) {
            return null;
        }
    }
    $value = unpack('Evalue',$bytes)['value'];
    return is_finite($value) ? $value : null;
}

$argument = $argv[1] ?? '10000';
$samples = filter_var($argument,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>100000]]);
if ($samples === false) {
    fwrite(STDERR,"Usage: php tools/verify_precision.php [random samples: 1..100000]\n");
    exit(2);
}

$previous = ini_get('serialize_precision');
$count = 0;
$test = static function (float $value) use (&$count): void {
    if (!is_finite($value)) {
        return;
    }

    ini_set('serialize_precision','-1');
    // Independent native PHP shortest-decimal representation. The public
    // library must preserve its numerical meaning with precision reduced.
    $expected = json_encode($value, JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
    $bits = pack('E',$value);
    foreach (['3','17'] as $precision) {
        ini_set('serialize_precision',$precision);
        $rendered = (string)new Number($value);
        $restored = NumberParser::parse($rendered);
        if (!is_float($restored) || pack('E',$restored) !== $bits
            || decimalLexeme($rendered) !== decimalLexeme($expected)
            || pack('E', (float) $rendered) !== $bits
            // Compare against a separately verified literal, not another
            // library function's interpretation of our rendered text.
            || NumericComparator::compareDecimal($value,$expected) !== 0
            || ini_get('serialize_precision') !== $precision) {
            throw new RuntimeException("Precision-invariant numerical text failed: $expected / $rendered at $precision");
        }
        ++$count;
    }
};

try {
    $test(0.0);
    $test(-0.0);
    for ($exponent = -1074; $exponent <= 1023; ++$exponent) {
        $bytes = pack('E',2.0 ** $exponent);
        foreach ([-4,-3,-2,-1,0,1,2,3,4] as $offset) {
            $value = adjacentMagnitude($bytes,$offset);
            if ($value !== null) {
                $test($value);
                $test(-$value);
            }
        }
    }
    for ($exponent = -323; $exponent <= 308; ++$exponent) {
        $bytes = pack('E',(float)('1e'.$exponent));
        foreach ([-4,-3,-2,-1,0,1,2,3,4] as $offset) {
            $value = adjacentMagnitude($bytes,$offset);
            if ($value !== null) {
                $test($value);
            }
        }
    }
    $random = new Random\Randomizer(new Random\Engine\Mt19937(195501));
    for ($i = 0; $i < $samples; ++$i) {
        $test(unpack('Evalue',$random->getBytes(8))['value']);
    }
} finally {
    ini_set('serialize_precision',(string)$previous);
}
printf("PHP %s (%d-bit): %d precision-invariant public numeric text checks passed.\n",PHP_VERSION,PHP_INT_SIZE*8,$count);
