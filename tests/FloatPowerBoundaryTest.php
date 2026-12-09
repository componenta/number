<?php

declare(strict_types=1);

use Componenta\Number\Exception\NumberDivisionByZeroException;
use Componenta\Number\Exception\NumberDomainException;
use Componenta\Number\Exception\NumberOverflowException;
use Componenta\Number\FloatMath as F;
use Componenta\Number\Number;

use function Componenta\Number\Tests\Support\floatResultBits;

require_once __DIR__.'/Support/ContractExpectations.php';

it('recovers a representable subnormal lost by native pow even for small exponents', function (float $base, int $exponent): void {
    // Python Fraction over the represented binary64 base independently
    // establishes that every exact power rounds to the smallest subnormal.
    $expected = '0000000000000001';
    $signed = $exponent % 2 !== 0 ? '8000000000000001' : $expected;
    foreach ([$exponent, (float) $exponent] as $n) {
        expect(bin2hex(pack('E', F::power($base, $n))))->toBe($expected)
            ->and(bin2hex(pack('E', F::power(-$base, $n))))->toBe($signed)
            ->and(floatResultBits((new Number($base))->power($n)->value))->toBe($expected);
    }
})->with([
    [1.696705536435954e46, -7],
    [1.0782750471021125e-27, 12],
    [1.2797789835649093e-25, 13],
    [1.085726189987556e19, -17],
    [0.0005385672567220938, 99],
]);

it('rounds exact powers of two to nearest-even across the representable limits', function (): void {
    foreach ([-1075, -1075.0] as $n) {
        expect(bin2hex(pack('E', F::power(2.0, $n))))->toBe('0000000000000000')
            ->and(bin2hex(pack('E', F::power(-2.0, $n))))->toBe('8000000000000000');
    }
    foreach ([1075, 1075.0] as $n) {
        expect(bin2hex(pack('E', F::power(0.5, $n))))->toBe('0000000000000000')
            ->and(bin2hex(pack('E', F::power(-0.5, $n))))->toBe('8000000000000000');
    }
    foreach ([-1074, -1074.0] as $n) {
        expect(bin2hex(pack('E', F::power(2.0, $n))))->toBe('0000000000000001');
    }
    expect(F::power(2.0, -1022))->toBe(PHP_FLOAT_MIN)
        ->and(F::power(2.0, 1023.0))->toBe(8.98846567431158e307)
        ->and(fn () => F::power(2.0, 1024))->toThrow(NumberOverflowException::class)
        ->and(fn () => F::power(2.0, 1024.0))->toThrow(NumberOverflowException::class);
});

it('handles integral float exponents outside the native integer range and preserves domain semantics', function (): void {
    expect(pack('E', F::power(1.0000000000000002, -1e300)))->toBe(pack('E', 0.0))
        ->and(fn () => F::power(0.9999999999999999, -1e300))->toThrow(NumberOverflowException::class)
        ->and(pack('E', F::power(0.9999999999999999, 1e300)))->toBe(pack('E', 0.0))
        ->and(F::power(-1.0, 1e300))->toBe(1.0)
        ->and(F::power(-2.0, 0.0))->toBe(1.0)
        ->and(F::power(4.0, 0.5))->toBe(2.0)
        ->and(bin2hex(pack('E', F::power(-0.0, 3.0))))->toBe('8000000000000000')
        ->and(bin2hex(pack('E', F::power(-0.0, 2.0))))->toBe('0000000000000000')
        ->and(bin2hex(pack('E', F::power(-0.0, 0.5))))->toBe('0000000000000000')
        ->and(fn () => F::power(-2.0, 0.5))->toThrow(NumberDomainException::class)
        ->and(fn () => F::power(0.0, -0.5))->toThrow(NumberDivisionByZeroException::class);
});

it('recovers the upper finite binade independently of platform pow accuracy', function (): void {
    // Feed the exact represented operand that exposed the 32-bit CI
    // discrepancy; do not depend on decimal-to-binary input conversion.
    $base = unpack('Ebase', hex2bin('3a9965fea53d6e3d'))['base'];
    foreach ([-12, -12.0] as $n) {
        expect(bin2hex(pack('E', F::power($base, $n))))->toBe('7feffffffffffff9');
    }
});
