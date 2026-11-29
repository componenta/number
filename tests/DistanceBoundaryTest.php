<?php

declare(strict_types=1);

use Componenta\Number\FloatMath as F;
use Componenta\Number\Exception\InvalidNumberException;
use Componenta\Number\Exception\NumberOverflowException;

it('rounds a subnormal Euclidean distance once in both dimensions', function (): void {
    $u = 5e-324;
    expect(F::distance3D(0,0,0,$u,$u,$u))->toBe(2*$u)
        ->and(F::distance3D(0,0,0,2*$u,2*$u,2*$u))->toBe(3*$u)
        ->and(F::distance3D(0,0,0,$u,2*$u,4*$u))->toBe(5*$u)
        ->and(F::distance3D(-$u,$u,0,0,0,$u))->toBe(2*$u)
        ->and(F::distance2D(-$u,$u,$u,-$u))->toBe(3*$u)
        ->and(pack('E',F::distance3D(-0.0,0.0,0.0,0.0,-0.0,0.0)))->toBe(pack('E',0.0));

    // Independent exact integer square root reference, in units of 2^-1074.
    foreach (range(-4,4) as $x) {
        foreach (range(-4,4) as $y) {
            foreach (range(-4,4) as $z) {
                $square = $x*$x + $y*$y + $z*$z;
                $floor = (int) sqrt($square);
                $units = $floor + (int)(4*$square > (2*$floor+1)**2);
                expect(F::distance3D(0,0,0,$x*$u,$y*$u,$z*$u))->toBe($units*$u);
            }
        }
    }
});

it('distinguishes the actual binary64 overflow boundary in Euclidean distance', function (): void {
    expect(F::distance3D(0,0,0,1.4179161638788345e308,1.0350494666415787e308,3.871523743272328e307))->toBe(PHP_FLOAT_MAX)
        ->and(F::distance3D(0,0,0,-1.4179161638788345e308,1.0350494666415787e308,-3.8715237432723285e307))->toBe(PHP_FLOAT_MAX)
        ->and(fn () => F::distance3D(0,0,0,1.0711212375804088e308,8.592041698369785e307,1.1602448431559876e308))->toThrow(NumberOverflowException::class)
        ->and(fn () => F::distance3D(0,0,0,5.3191761672449344e305,1.7845036488192244e308,2.172994267062772e307))->toThrow(NumberOverflowException::class)
        ->and(F::distance2D(0,0,PHP_FLOAT_MAX,0))->toBe(PHP_FLOAT_MAX)
        ->and(fn () => F::distance2D(0,0,PHP_FLOAT_MAX,PHP_FLOAT_MAX))->toThrow(NumberOverflowException::class)
        ->and(fn () => F::distance3D(-PHP_FLOAT_MAX,0,0,PHP_FLOAT_MAX,0,0))->toThrow(NumberOverflowException::class);
});

it('checks all coordinate inputs before classifying overflow', function (): void {
    expect(fn () => F::distance2D(-PHP_FLOAT_MAX,NAN,PHP_FLOAT_MAX,0))->toThrow(InvalidNumberException::class)
        ->and(fn () => F::distance3D(-PHP_FLOAT_MAX,0,NAN,PHP_FLOAT_MAX,0,0))->toThrow(InvalidNumberException::class)
        ->and(fn () => F::distance3D(-PHP_FLOAT_MAX,0,0,PHP_FLOAT_MAX,0,INF))->toThrow(InvalidNumberException::class)
        ->and(F::distance2D(1,2,4,6))->toBe(5.0)
        ->and(F::distance3D(1,2,3,3,5,9))->toBe(7.0);
});
