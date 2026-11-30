<?php

declare(strict_types=1);

require __DIR__.'/bootstrap.php';

use Componenta\Number\Exception\NumberDivisionByZeroException;
use Componenta\Number\Exception\NumberOverflowException;
use Componenta\Number\Number;

$fixture = json_decode(file_get_contents(__DIR__.'/../tests/Fixtures/mixed-arithmetic-oracle.json'), true, flags: JSON_THROW_ON_ERROR);
$rows = $fixture['widths'][PHP_INT_SIZE * 8];
$decode = static fn (string $kind, string $value): int|float => $kind === 'int'
    ? (int) $value : unpack('Evalue', hex2bin($value))['value'];
foreach ($rows as $row) {
    [$method, $ak, $av, $bk, $bv, $expected] = $row;
    $a = new Number($decode($ak, $av));
    $b = $decode($bk, $bv);
    foreach ([$b, new Number($b)] as $operand) {
        try {
            $result = $a->$method($operand)->value;
            if (!is_float($result)) {
                throw new RuntimeException('Expected a native float result.');
            }
            $actual = bin2hex(pack('E', $result));
        } catch (NumberOverflowException) {
            $actual = 'overflow';
        } catch (NumberDivisionByZeroException) {
            $actual = 'division_by_zero';
        }
        if ($actual !== $expected) {
            throw new RuntimeException(json_encode([$row, is_object($operand) ? 'wrapped' : 'scalar', $actual], JSON_THROW_ON_ERROR));
        }
    }
}
printf("PHP %s (%d-bit): %d independent mixed arithmetic checks passed.\n", PHP_VERSION, PHP_INT_SIZE * 8, 2 * count($rows));
