<?php

declare(strict_types=1);

use Componenta\Number\Number;
use Componenta\Number\NumericComparator;
use Componenta\Number\Percentage;

function nativeBoundaryOracle(): array
{
    return json_decode(
        file_get_contents(__DIR__.'/Fixtures/native-boundary-oracle.json'),
        true,
        flags: JSON_THROW_ON_ERROR,
    )[PHP_INT_SIZE * 8];
}

it('orders adjacent native integer and binary64 values using independent exact rational expectations', function (): void {
    foreach (nativeBoundaryOracle()['comparison'] as [$integer, $bits, $expected]) {
        $integer = (int) $integer;
        $floating = unpack('Evalue', hex2bin($bits))['value'];
        expect(NumericComparator::compareNative($integer, $floating))->toBe($expected)
            ->and(NumericComparator::compareNative($floating, $integer))->toBe(-$expected)
            ->and((new Number($integer))->equals($floating))->toBe($expected === 0)
            ->and((new Number($floating))->compareTo($integer))->toBe(-$expected);
    }
});

it('floors canonical decimal percentages exactly when ordinary binary64 arithmetic crosses an integer boundary', function (): void {
    $previous = ini_get('serialize_precision');
    try {
        foreach (['-1', '3'] as $precision) {
            ini_set('serialize_precision', $precision);
            foreach (nativeBoundaryOracle()['percentage'] as [$count, $rate, $expected]) {
                expect(Percentage::floorOf((int) $count, (float) $rate))->toBe((int) $expected, "$count * $rate / 100");
            }
        }
    } finally {
        ini_set('serialize_precision', (string) $previous);
    }
});
