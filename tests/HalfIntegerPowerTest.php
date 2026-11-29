<?php

declare(strict_types=1);

use Componenta\Number\Exception\NumberDomainException;
use Componenta\Number\Exception\NumberDivisionByZeroException;
use Componenta\Number\Exception\NumberOverflowException;
use Componenta\Number\FloatMath as F;
use Componenta\Number\Number;

it('rounds sensitive half-integer powers against independently computed rational square roots', function (string $baseBits, float $exponent, string $expected): void {
    // Python Fraction and integer isqrt: raise the represented operand to
    // twice the exponent, then compare exact squared rounding midpoints.
    // No native pow or library helper determines these expected values.
    $base = unpack('Ebase', hex2bin($baseBits))['base'];
    if ($expected === '7ff0000000000000') {
        expect(fn () => F::power($base, $exponent))->toThrow(NumberOverflowException::class)
            ->and(fn () => (new Number($base))->power($exponent))->toThrow(NumberOverflowException::class);
        return;
    }
    expect(bin2hex(pack('E', F::power($base, $exponent))))->toBe($expected)
        ->and(bin2hex(pack('E', (new Number($base))->power($exponent)->value)))->toBe($expected);
})->with([
    ['47d62bb8db0d418c', -8.5, '0000000000000001'],
    ['47d62bb8db0d418d', -8.5, '0000000000000001'],
    ['47d62bb8db0d418e', -8.5, '0000000000000000'],
    ['6cb965fea53d6e3b', -1.5, '0000000000000001'],
    ['6cb965fea53d6e3c', -1.5, '0000000000000001'],
    ['6cb965fea53d6e3d', -1.5, '0000000000000000'],
    ['132428a2f98d728a', 1.5, '0000000000000000'],
    ['132428a2f98d728b', 1.5, '0000000000000001'],
    ['132428a2f98d728c', 1.5, '0000000000000001'],
    ['3eff3bd891658bcb', 71.5, '0000000000000000'],
    ['3eff3bd891658bcc', 71.5, '0000000000000001'],
    ['3eff3bd891658bcd', 71.5, '0000000000000001'],
    ['4010000000000000', -537.5, '0000000000000000'],
    ['4010000000000000', -536.5, '0000000000000002'],
    ['4030000000000000', -268.5, '0000000000000001'],
    ['4010000000000000', 511.5, '7fe0000000000000'],
    ['4010000000000000', 512.5, '7ff0000000000000'],
    ['3fd0000000000000', -512.5, '7ff0000000000000'],
    ['3fd0000000000000', 537.5, '0000000000000000'],
    ['4000000000000000', 1023.5, '7fe6a09e667f3bcd'],
    ['4000000000000000', 1024.5, '7ff0000000000000'],
    ['3fe0000000000000', -1023.5, '7fe6a09e667f3bcd'],
]);

it('retains real-domain and ordinary fractional power behavior', function (): void {
    expect(F::power(4.0, 1.5))->toBe(8.0)
        ->and(F::power(4.0, -1.5))->toBe(0.125)
        ->and(F::power(16.0, 0.25))->toBe(2.0)
        ->and(F::power(0.0, 1.5))->toBe(0.0)
        ->and(F::power(1.0, -1.5))->toBe(1.0)
        ->and(fn () => F::power(-4.0, 1.5))->toThrow(NumberDomainException::class)
        ->and(fn () => F::power(0.0, -1.5))->toThrow(NumberDivisionByZeroException::class);
});
