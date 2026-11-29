<?php

declare(strict_types=1);

use Componenta\Number\Percentage;
use Componenta\Number\Exception\NumberOverflowException;

it('does not throw on a representable result at the largest finite float', function (string $operation, float $a, float $b): void {
    // Exact Fraction calculations round to PHP_FLOAT_MAX, not infinity.
    foreach ([1.0, -1.0] as $signA) {
        foreach ([1.0, -1.0] as $signB) {
            expect(Percentage::$operation($a*$signA,$b*$signB))->toBe(PHP_FLOAT_MAX*$signA*$signB);
        }
    }
})->with([
    ['ratio',6.197453927812296e72,3.4474481810194793e-234],
    ['ratio',5.165081722786637e275,2.8731720796064717e-31],
    ['ratio',464569844888.3709,2.584255543279649e-295],
    ['of',8.69531741143957e65,2.067426696232237e244],
    ['of',7.649228292249543e37,2.350162743454525e272],
    ['of',9.561483480916067e126,1.8801403970946173e183],
]);

it('does not hide a true rounding overflow by returning the largest finite float', function (float $a, float $b): void {
    foreach ([1.0,-1.0] as $signA) {
        foreach ([1.0,-1.0] as $signB) {
            expect(fn () => Percentage::of($a*$signA,$b*$signB))->toThrow(NumberOverflowException::class);
        }
    }
})->with([
    [3.942917226109901e114,4.5592971695120455e195],
    [2.918763901446048e76,6.159090613569949e233],
    [3.0846990031723883e90,5.827774875323393e219],
    [1.1621773902321465e225,1.5468319638392073e85],
]);

it('rounds extreme percentages once and preserves the sign of zero', function (): void {
    $unit = 5e-324;
    // Exact integer multiples of the smallest positive binary64.
    expect(pack('E',Percentage::of($unit,50)))->toBe(pack('E',0.0))
        ->and(pack('E',Percentage::of(-$unit,50)))->toBe(pack('E',-0.0))
        ->and(Percentage::of(3*$unit,50))->toBe(2*$unit)
        ->and(Percentage::of($unit,150))->toBe(2*$unit)
        ->and(Percentage::of($unit,250))->toBe(2*$unit)
        ->and(Percentage::ratio($unit,200))->toBe(0.0)
        ->and(pack('E',Percentage::ratio($unit,-200)))->toBe(pack('E',-0.0))
        ->and(Percentage::ratio(3*$unit,200))->toBe(2*$unit)
        ->and(Percentage::ratio(5*$unit,200))->toBe(2*$unit)
        ->and(pack('E',Percentage::of(-0.0,20)))->toBe(pack('E',-0.0))
        ->and(pack('E',Percentage::ratio(0.0,-20)))->toBe(pack('E',-0.0));
});
