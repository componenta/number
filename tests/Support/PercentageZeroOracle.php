<?php

declare(strict_types=1);

namespace Componenta\Number\Tests\Support;

use Componenta\Number\Exception\NumberDivisionByZeroException;
use Componenta\Number\Percentage;

/** @return \Generator<int, array{mixed, mixed, string}> */
function percentageZeroCases(): \Generator
{
    // Both signs of zero, along with nonzero operands of both signs.
    // IEEE multiplication and division use the XOR of operand signs,
    // even when an exact zero is produced. Do not derive the oracle
    // using the production arithmetic or another PHP float operation.
    $zeros = ['0000000000000000', '8000000000000000'];
    $magnitudes = [
        '0000000000000001', '0010000000000000', '3ff0000000000000',
        '4059000000000000', '7fefffffffffffff',
    ];
    $decode = static fn (string $bits): float => unpack('Evalue', hex2bin($bits))['value'];
    $nonzero = [];
    foreach ($magnitudes as $bits) {
        $nonzero[] = $bits;
        $nonzero[] = dechex(hexdec($bits[0]) + 8) . substr($bits, 1);
    }
    $expectedZero = static fn (string $a, string $b): string =>
        $zeros[(int) ((hexdec($a[0]) >= 8) !== (hexdec($b[0]) >= 8))];

    foreach ($zeros as $z) {
        foreach (array_merge($zeros, $nonzero) as $other) {
            $expected = $expectedZero($z, $other);
            yield [bin2hex(pack('E', Percentage::of($decode($z), $decode($other)))), $expected, "percentage of zero/$z/$other"];
            yield [bin2hex(pack('E', Percentage::of($decode($other), $decode($z)))), $expected, "zero percent/$other/$z"];
        }
        foreach ($nonzero as $total) {
            yield [bin2hex(pack('E', Percentage::ratio($decode($z), $decode($total)))),
                $expectedZero($z, $total), "zero ratio/$z/$total"];
        }
        foreach (array_merge($zeros, $nonzero) as $part) {
            $actual = null;
            try {
                Percentage::ratio($decode($part), $decode($z));
            } catch (NumberDivisionByZeroException $error) {
                $actual = get_class($error);
            }
            yield [$actual, NumberDivisionByZeroException::class, "zero divisor/$part/$z"];
        }
    }
}
