<?php

declare(strict_types=1);

use Componenta\Number\FloatMath as F;
use Componenta\Number\Percentage;

it('rounds dyadic midpoint coefficients to even throughout the represented range', function (): void {
    $unit = 5e-324;
    expect(pack('E', F::lerp(0.0, $unit, 0.5)))->toBe(pack('E', 0.0))
        ->and(pack('E', F::lerp(-$unit, 0.0, 0.5)))->toBe(pack('E', -0.0))
        ->and(F::lerp(0.0, 3.0*$unit, 0.5))->toBe(2.0*$unit)
        ->and(F::lerp(0.0, 5.0*$unit, 0.5))->toBe(2.0*$unit)
        ->and(F::lerp(1.0, 1.0 + 2.0**-52, 0.5))->toBe(1.0)
        ->and(F::lerp(1.0 + 2.0**-52, 1.0 + 2.0**-51, 0.5))->toBe(1.0 + 2.0**-51)
        ->and(pack('E', F::lerp(-PHP_FLOAT_MAX, PHP_FLOAT_MAX, 0.5)))->toBe(pack('E', 0.0))
        ->and(pack('E', F::lerp(-0.0, -0.0, 0.5)))->toBe(pack('E', -0.0));
});

it('rounds ratios exactly for power-of-two and non-dyadic denominators', function (): void {
    expect(F::map(2.5, 0.0, 10.0, 0.0, 1.0))->toBe(0.25)
        ->and(F::map(1.0, 0.0, 3.0, 0.0, 1.0))->toBe(0.3333333333333333)
        ->and(F::map(2.0, 0.0, 3.0, 0.0, 1.0))->toBe(0.6666666666666666)
        ->and(Percentage::ratio(1.0, 3.0))->toBe(33.333333333333336)
        ->and(Percentage::ratio(-1.0, 3.0))->toBe(-33.333333333333336);
});
