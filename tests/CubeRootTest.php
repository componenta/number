<?php

declare(strict_types=1);

use Componenta\Number\FloatMath;
use Componenta\Number\Number;
use Componenta\Number\Exception\InvalidNumberException;

it('returns exact cube roots of representable powers of eight across binary64', function (): void {
    for ($exponent = -358; $exponent <= 341; ++$exponent) {
        $input = 2.0 ** (3*$exponent);
        $expected = 2.0 ** $exponent;
        expect(FloatMath::cbrt($input))->toBe($expected)
            ->and(FloatMath::cbrt(-$input))->toBe(-$expected);
    }
});

it('preserves signed zero and the real cube-root domain', function (): void {
    expect(FloatMath::cbrt(27.0))->toBe(3.0)
        ->and(FloatMath::cbrt(-125.0))->toBe(-5.0)
        ->and(pack('E',FloatMath::cbrt(-0.0)))->toBe(pack('E',-0.0))
        ->and(pack('E',FloatMath::cbrt(0.0)))->toBe(pack('E',0.0))
        ->and((new Number(-27))->cbrt()->value)->toBe(-3.0)
        ->and(fn () => FloatMath::cbrt(NAN))->toThrow(InvalidNumberException::class)
        ->and(fn () => FloatMath::cbrt(INF))->toThrow(InvalidNumberException::class)
        ->and(fn () => FloatMath::cbrt(-INF))->toThrow(InvalidNumberException::class);
});
