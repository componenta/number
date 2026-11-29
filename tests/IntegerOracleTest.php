<?php
declare(strict_types=1);

use Componenta\Number\IntegerMath as M;
use Componenta\Number\Exception\NumberOverflowException;
use Componenta\Number\Exception\NumberDivisionByZeroException;

it('agrees with independent arbitrary-precision integer arithmetic', function (): void {
    $fixture=json_decode(file_get_contents(__DIR__.'/Fixtures/integer-oracle.json'), true, flags: JSON_THROW_ON_ERROR);
    foreach ($fixture['widths'][(string)(PHP_INT_SIZE*8)] as $row) {
        [$a,$b]=[(int)$row[0],(int)$row[1]];
        foreach ([
            'checkedAdd'=>2,'checkedSubtract'=>3,'checkedMultiply'=>4,
            'saturatingAdd'=>5,'saturatingSubtract'=>6,'saturatingMultiply'=>7,
            'divide'=>8,'floorDiv'=>9,'ceilDiv'=>10,'remainder'=>11,'modulo'=>12,
        ] as $method=>$index) {
            $expected=$row[$index];
            $op=static fn () => M::$method($a,$b);
            if ($expected === null) {
                expect($op)->toThrow($b===0 && $index>=8 ? NumberDivisionByZeroException::class : NumberOverflowException::class);
            } else {
                expect($op())->toBe((int)$expected);
            }
        }
    }
});
