<?php

declare(strict_types=1);

use Componenta\Number\Exception\NumberDomainException;
use Componenta\Number\Exception\NumberDivisionByZeroException;
use Componenta\Number\Exception\NumberOverflowException;
use Componenta\Number\FloatMath as F;
use Componenta\Number\Number;

use function Componenta\Number\Tests\Support\floatResultBits;

require_once __DIR__.'/Support/ContractExpectations.php';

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
        ->and(floatResultBits((new Number($base))->power($exponent)->value))->toBe($expected);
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
        ->and(pack('E', F::power(0.0, 1.5)))->toBe(pack('E', 0.0))
        ->and(F::power(1.0, -1.5))->toBe(1.0)
        ->and(fn () => F::power(-4.0, 1.5))->toThrow(NumberDomainException::class)
        ->and(fn () => F::power(0.0, -1.5))->toThrow(NumberDivisionByZeroException::class);
});

it('rounds ordinary reciprocal half-integer powers on the correct binary64 exponent grid', function (float $base, float $exponent, string $expected): void {
    // Independent Fraction exponentiation and integer isqrt. These
    // non-dyadic reciprocals require the actual rational root exponent,
    // not merely the difference of the numerator/denominator bit lengths.
    expect(bin2hex(pack('E', F::power($base, $exponent))))->toBe($expected);
})->with([
    [1.125, -1.5, '3fead1536fff1777'],
    [1.125, -6.5, '3fddc3894c161baf'],
    [1.25, -0.5, '3fec9f25c5bfedd9'],
    [1.25, -1.5, '3fe6e5b7d16657e1'],
    [1.5, -3.5, '3fcef765426d3deb'],
    [1.75, -0.5, '3fe83091e6a7f7e7'],
    [2.5, -2.5, '3fb9e7c6e43390b7'],
    [3.25, -8.5, '3f075d60ffcff7ed'],
    [0.75, -6.5, '4019f392d1624179'],
    [0.3125, -1.5, '4016e5b7d16657e1'],
    [0.625, -2.5, '4009e7c6e43390b7'],
]);
