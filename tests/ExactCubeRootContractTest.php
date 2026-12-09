<?php

declare(strict_types=1);

use Componenta\Number\FloatMath as F;
use Componenta\Number\Number;

use function Componenta\Number\Tests\Support\floatResultBits;

require_once __DIR__.'/Support/ContractExpectations.php';

it('rounds cube roots to the independently verified nearest-even binary64 value', function (string $input, string $expected): void {
    // Exact integer/rational cube-root oracle over represented inputs.
    $value = unpack('Evalue', hex2bin($input))['value'];
    expect(bin2hex(pack('E', F::cbrt($value))))->toBe($expected)
        ->and(floatResultBits((new Number($value))->cbrt()->value))->toBe($expected)
        ->and(bin2hex(pack('E', F::cbrt(-$value))))->toBe(dechex(hexdec($expected[0]) ^ 8) . substr($expected, 1));
})->with([
    ['0170000000000000', '2b1965fea53d6e3d'],
    ['0860000000000000', '2d6965fea53d6e3d'],
    ['0f50000000000000', '2fb965fea53d6e3d'],
    ['1640000000000000', '320965fea53d6e3d'],
    ['1d30000000000000', '345965fea53d6e3d'],
    ['2420000000000000', '36a965fea53d6e3d'],
    ['2b10000000000000', '38f965fea53d6e3d'],
    ['3200000000000000', '3b4965fea53d6e3d'],
    ['38f0000000000000', '3d9965fea53d6e3d'],
    ['3fe0000000000000', '3fe965fea53d6e3d'],
]);

it('preserves both zero signs and exact cube-root powers of two', function (): void {
    expect(pack('E', F::cbrt(-0.0)))->toBe(pack('E', -0.0))
        ->and(pack('E', F::cbrt(0.0)))->toBe(pack('E', 0.0));
    foreach ([-358, -341, -1, 0, 1, 341] as $power) {
        $value = 2.0 ** (3 * $power);
        $root = 2.0 ** $power;
        expect(F::cbrt($value))->toBe($root)->and(F::cbrt(-$value))->toBe(-$root);
    }
});
