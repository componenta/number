<?php

declare(strict_types=1);

require __DIR__.'/bootstrap.php';

use Componenta\Number\Exception\NumberDivisionByZeroException;
use Componenta\Number\Exception\NumberOverflowException;
use Componenta\Number\FloatMath;
use Componenta\Number\NumericComparator;

$fixture = json_decode(file_get_contents(__DIR__.'/../tests/Fixtures/binary64-basic-oracle.json'), true, flags: JSON_THROW_ON_ERROR);
foreach ($fixture['arithmetic'] as [$method, $left, $right, $expected]) {
    $a = unpack('Evalue', hex2bin($left))['value'];
    $b = unpack('Evalue', hex2bin($right))['value'];
    try {
        $actual = bin2hex(pack('E', FloatMath::$method($a, $b)));
    } catch (NumberOverflowException) {
        $actual = 'overflow';
    } catch (NumberDivisionByZeroException) {
        $actual = 'division_by_zero';
    }
    if ($actual !== $expected) {
        throw new RuntimeException(json_encode([$method, $left, $right, $expected, $actual], JSON_THROW_ON_ERROR));
    }
}
foreach ($fixture['parity'] as [$bits, $expected]) {
    $value = unpack('Evalue', hex2bin($bits))['value'];
    if (NumericComparator::isIntegral($value) !== ($expected !== null)
        || NumericComparator::isEven($value) !== ($expected === 0)
        || NumericComparator::isOdd($value) !== ($expected === 1)) {
        throw new RuntimeException("Incorrect parity for $bits");
    }
}
printf("PHP %s (%d-bit): %d independent binary64 arithmetic and parity checks passed.\n", PHP_VERSION, PHP_INT_SIZE * 8,
    count($fixture['arithmetic']) + count($fixture['parity']));
