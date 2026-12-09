<?php

declare(strict_types=1);

use Componenta\Number\Exception\NumberOverflowException;
use Componenta\Number\FloatMath as F;
use Componenta\Number\Number;

use function Componenta\Number\Tests\Support\floatResultBits;

require_once __DIR__.'/Support/ContractExpectations.php';

it('retains every native integer exponent bit above binary64 integer precision', function (): void {
    // Independent directed Decimal ln/exp bounds certify the expected bits.
    $cases = [
        [1.0000000000000002, '9007199254740993', '401d8e64b8d4ddae'],
        [0.9999999999999999, '-9007199254740993', '4005bf0a8b14576a'],
        [-1.0000000000000002, '9007199254740993', 'c01d8e64b8d4ddae'],
        [1.0000000000000002, '3196577161300664269', '7feffffffffffffe'],
        [0.9999999999999999, '-6393154322601327474', '7fefffffffffffff'],
        [-0.9999999999999999, '-6393154322601327473', 'ffeffffffffffffe'],
        [0.9999999999999999, '6711563375777760776', '0000000000000001'],
        [-0.9999999999999999, '6711563375777760773', '8000000000000001'],
        [1.0000000000000002, '-3355781687888880947', '0000000000000001'],
        [-1.0000000000000002, '-3355781687888880947', '8000000000000001'],
        [0.9999999999999999, '6711563375777760777', '0000000000000000'],
        [-1.0000000000000002, '-3355781687888880949', '8000000000000000'],
    ];
    foreach ($cases as [$base, $exponent, $expected]) {
        expect(bin2hex(pack('E', F::power($base, (int) $exponent))))->toBe($expected)
            ->and(floatResultBits((new Number($base))->power((int) $exponent)->value))->toBe($expected);
    }
})->skip(PHP_INT_SIZE !== 8, 'Requires a 64-bit native integer exponent.');

it('distinguishes adjacent finite and overflowing large integer powers', function (): void {
    expect(fn () => F::power(1.0000000000000002, (int) '3196577161300664270'))
        ->toThrow(NumberOverflowException::class)
        ->and(fn () => F::power(0.9999999999999999, (int) '-6393154322601327475'))
        ->toThrow(NumberOverflowException::class)
        ->and(fn () => F::power(-0.9999999999999999, (int) '-6393154322601327475'))
        ->toThrow(NumberOverflowException::class);
})->skip(PHP_INT_SIZE !== 8, 'Requires a 64-bit native integer exponent.');

it('handles native exponent limits without negating the minimum integer', function (): void {
    expect(bin2hex(pack('E', F::power(2.0, PHP_INT_MIN))))->toBe('0000000000000000')
        ->and(bin2hex(pack('E', F::power(-2.0, PHP_INT_MIN + 1))))->toBe('8000000000000000')
        ->and(bin2hex(pack('E', F::power(0.5, PHP_INT_MAX))))->toBe('0000000000000000')
        ->and(F::power(-1.0, PHP_INT_MAX))->toBe(-1.0)
        ->and(F::power(-1.0, PHP_INT_MIN))->toBe(1.0)
        ->and(fn () => F::power(2.0, PHP_INT_MAX))->toThrow(NumberOverflowException::class)
        ->and(fn () => F::power(0.5, PHP_INT_MIN))->toThrow(NumberOverflowException::class);
});
