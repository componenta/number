<?php

declare(strict_types=1);

use Componenta\Number\FloatMath as F;

it('does not accept an exact difference exceeding the represented absolute tolerance', function (): void {
    $unit = 5e-324;
    expect(F::isApproximatelyEqual(1.0,-$unit,1.0,0.0))->toBeFalse()
        ->and(F::isApproximatelyEqual(-1.0,$unit,1.0,0.0))->toBeFalse()
        ->and(F::isApproximatelyEqual(1.0,$unit,1.0,0.0))->toBeTrue()
        ->and(F::isApproximatelyEqual(1.0,-$unit,1.0+PHP_FLOAT_EPSILON,0.0))->toBeTrue()
        ->and(F::isApproximatelyEqual(PHP_FLOAT_MAX,-1.0,PHP_FLOAT_MAX,0.0))->toBeFalse()
        ->and(F::isApproximatelyEqual(PHP_FLOAT_MAX,1.0,PHP_FLOAT_MAX,0.0))->toBeTrue()
        ->and(F::isApproximatelyEqual(1.0,0.0,1.0,0.0))->toBeTrue();
});

it('compares the exact relative allowance instead of accepting equal rounded products', function (): void {
    $unit = 5e-324;
    expect(F::isApproximatelyEqual(1.0,-$unit,0.0,1.0))->toBeFalse()
        ->and(F::isApproximatelyEqual(-1.0,$unit,0.0,1.0))->toBeFalse()
        ->and(F::isApproximatelyEqual(1.0,$unit,0.0,1.0))->toBeTrue()
        ->and(F::isApproximatelyEqual(PHP_FLOAT_MAX,-1.0,0.0,1.0))->toBeFalse()
        ->and(F::isApproximatelyEqual($unit,2*$unit,0.0,0.5))->toBeTrue()
        ->and(F::isApproximatelyEqual($unit,2*$unit,0.0,0.5-PHP_FLOAT_EPSILON/4))->toBeFalse()
        ->and(F::isApproximatelyEqual(1.0,-$unit,2.0,1.0))->toBeTrue()
        ->and(F::isApproximatelyEqual(2.0,1.0,0.0,0.5))->toBeTrue();
});

it('accepts either exact tolerance without changing inclusive boundary or symmetry', function (): void {
    $unit = 5e-324;
    foreach ([
        [1.0,0.75,0.25,0.0,true],
        [1.0,0.75,0.25-PHP_FLOAT_EPSILON/8,0.0,false],
        [1.0,0.75,0.0,0.25,true],
        [1.0,0.75,0.0,0.25-PHP_FLOAT_EPSILON/8,false],
        [1.0,0.75,0.25-PHP_FLOAT_EPSILON/8,0.25,true],
        [1.0,0.75,0.25,0.25-PHP_FLOAT_EPSILON/8,true],
        [0.0,-0.0,0.0,0.0,true],
        [0.0,$unit,0.0,0.0,false],
        [0.0,$unit,0.0,1.0,true],
        [PHP_FLOAT_MAX,-PHP_FLOAT_MAX,PHP_FLOAT_MAX,1.0,false],
    ] as [$a,$b,$absolute,$relative,$expected]) {
        expect(F::isApproximatelyEqual($a,$b,$absolute,$relative))->toBe($expected)
            ->and(F::isApproximatelyEqual($b,$a,$absolute,$relative))->toBe($expected);
    }
});
