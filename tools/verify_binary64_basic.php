<?php

declare(strict_types=1);

require __DIR__.'/bootstrap.php';

use Componenta\Number\Exception\NumberDivisionByZeroException;
use Componenta\Number\Exception\NumberOverflowException;
use Componenta\Number\FloatMath;
use Componenta\Number\Number;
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
foreach ($fixture['squareRoot'] as [$input, $expected]) {
    $value = unpack('Evalue', hex2bin($input))['value'];
    $number = new Number($value);
    $power = $input === '8000000000000000' ? '0000000000000000' : $expected;
    foreach ([
        [FloatMath::sqrt($value), $expected, 'sqrt'],
        [$number->sqrt()->value, $expected, 'Number::sqrt'],
        [FloatMath::power($value, 0.5), $power, 'power'],
        [$number->power(0.5)->value, $power, 'Number::power'],
    ] as [$actual, $wanted, $method]) {
        if (!is_float($actual) || bin2hex(pack('E', $actual)) !== $wanted) {
            throw new RuntimeException("Incorrect $method for $input: expected $wanted, got " . bin2hex(pack('E', $actual)));
        }
    }
}
printf("PHP %s (%d-bit): %d independent binary64 arithmetic and parity checks passed.\n", PHP_VERSION, PHP_INT_SIZE * 8,
    count($fixture['arithmetic']) + count($fixture['parity']) + 4 * count($fixture['squareRoot']));
