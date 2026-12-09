<?php

declare(strict_types=1);

use Componenta\Number\Exception\NumberOverflowException;
use Componenta\Number\FloatMath as F;
use Componenta\Number\Number;

use function Componenta\Number\Tests\Support\floatResultBits;

require_once __DIR__.'/Support/ContractExpectations.php';

it('retains nonzero binary64 results at fractional power underflow boundaries', function (string $baseBits, string $exponentBits): void {
    // Independently certified with outward Decimal ln/exp bounds over
    // the exact represented operands. All results round to 2^-1074.
    $base = unpack('Ebase', hex2bin($baseBits))['base'];
    $exponent = unpack('Eexponent', hex2bin($exponentBits))['exponent'];
    expect(bin2hex(pack('E', F::power($base, $exponent))))->toBe('0000000000000001')
        ->and(floatResultBits((new Number($base))->power($exponent)->value))->toBe('0000000000000001');
})->with([
    ['4fbeb8b3d455956c', 'c011000000000000'],
    ['549b450fd29e7f54', 'c00a000000000000'],
    ['5dcb6e8aeee17ed5', 'c002000000000000'],
    ['665381147622f886', 'bffc000000000000'],
    ['198a402feeb9c533', '3ffc000000000000'],
    ['2e0428a2f98d728b', '400e000000000000'],
    ['3b86c19f9608f652', '402e800000000000'],
    ['3df79d337ce1ca92', '404118cf3dc88553'],
    ['55233260eaa0ec40', 'c009595d5dfd7870'],
    ['429b612c61e32422', 'c03921a9045f5535'],
    ['3075ace36deaaed8', '40115e90050e6847'],
    ['42af6fdc73079a07', 'c038723023e5a79a'],
]);

it('preserves exact power-of-two identities and nearest-even ties for nonintegral powers', function (): void {
    // (2^k)^(n/k) = 2^n exactly for these represented exponents.
    foreach ([4, 8, 16, 32] as $denominator) {
        foreach ([-17, -7, -3, 1, 3, 7, 17] as $numerator) {
            $exponent = $numerator / (float) $denominator;
            expect(F::power(2.0 ** $denominator, $exponent))->toBe(2.0 ** $numerator)
                ->and(F::power(2.0 ** -$denominator, $exponent))->toBe(2.0 ** -$numerator);
        }
        $tie = -1075.0 / $denominator;
        expect(pack('E', F::power(2.0 ** $denominator, $tie)))->toBe(pack('E', 0.0))
            ->and(pack('E', F::power(2.0 ** -$denominator, -$tie)))->toBe(pack('E', 0.0))
            ->and(F::power(2.0 ** $denominator, -1073.0 / $denominator))->toBe(2.0 * 5e-324)
            ->and(F::power(2.0 ** $denominator, 1023.0 / $denominator))->toBe(2.0 ** 1023)
            ->and(fn () => F::power(2.0 ** $denominator, 1025.0 / $denominator))
            ->toThrow(NumberOverflowException::class);
    }
});

it('rounds a represented negative third as a fractional exponent', function (): void {
    // Three times the represented exponent is -1 + 2^-54 exactly.
    // Its power of two lies between 0.5 and the next rounding midpoint.
    $exponent = -1.0 / 3.0;
    expect(F::power(8.0, $exponent))->toBe(0.5)
        ->and((new Number(8))->power($exponent)->value)->toBe(0.5);
});
