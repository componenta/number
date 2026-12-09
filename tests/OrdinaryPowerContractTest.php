<?php

declare(strict_types=1);

use Componenta\Number\FloatMath as F;
use Componenta\Number\Number;
use Componenta\Number\Exception\NumberDomainException;

use function Componenta\Number\Tests\Support\floatResultBits;

require_once __DIR__.'/Support/ContractExpectations.php';

it('rounds ordinary powers independently of inaccurate native libm implementations', function (string $base, string $exponent, string $expected): void {
    // Independent directed Decimal ln/exp oracle. The first case was
    // 120 ULPs wrong in the actual i386 PHP 8.4.28 CI run.
    $a = unpack('Evalue', hex2bin($base))['value'];
    $b = unpack('Evalue', hex2bin($exponent))['value'];
    expect(bin2hex(pack('E', F::power($a, $b))))->toBe($expected)
        ->and(floatResultBits((new Number($a))->power($b)->value))->toBe($expected);
})->with([
    ['280da8230622c973', 'bff2c7954871dc72', '5bf68186f51ba1b5'],
]);

it('handles extremely small represented exponents without changing a power that rounds to one', function (): void {
    foreach ([5e-324, PHP_FLOAT_MIN, 0.5, 1.0, 2.0, PHP_FLOAT_MAX] as $base) {
        foreach ([5e-324, -5e-324, 2.0 ** -65, -(2.0 ** -65)] as $exponent) {
            expect(F::power($base, $exponent))->toBe(1.0);
        }
    }
    expect(fn () => F::power(-2.0, 5e-324))->toThrow(NumberDomainException::class)
        ->and(pack('E', F::power(-0.0, 0.5)))->toBe(pack('E', 0.0))
        ->and(pack('E', F::power(-0.0, 1.0)))->toBe(pack('E', -0.0));
});

it('retains exact integral powers and sign parity outside the old range guards', function (): void {
    expect(F::power(1.25, 3))->toBe(1.953125)
        ->and(F::power(-1.25, 3.0))->toBe(-1.953125)
        ->and(F::power(-1.25, 2))->toBe(1.5625)
        ->and(F::power(4.0, -2))->toBe(0.0625)
        ->and(F::power(16.0, 0.75))->toBe(8.0)
        ->and(F::power(16.0, -0.75))->toBe(0.125)
        ->and(F::power(16.0, 1.5))->toBe(64.0)
        ->and(F::power(16.0, -1.5))->toBe(0.015625);
});

it('rounds exact integral float powers at halfway values without losing low integer bits', function (): void {
    // The integer squares are exact: 10000000200000001 and
    // 10000000600000009. They are halfway at spacing two and round down
    // to an even binary significand. Signed exponents and return types
    // are tested separately by the mixed-operand and integer contracts.
    expect(bin2hex(pack('E', F::power(100000001.0, 2))))->toBe('4341c3793dd66100')
        ->and(bin2hex(pack('E', F::power(-100000003.0, 2.0))))->toBe('4341c37949c22304');
});
