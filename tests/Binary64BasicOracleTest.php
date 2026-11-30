<?php

declare(strict_types=1);

use Componenta\Number\Exception\NumberDivisionByZeroException;
use Componenta\Number\Exception\NumberOverflowException;
use Componenta\Number\FloatMath;
use Componenta\Number\Number;
use Componenta\Number\NumericComparator;

function binary64BasicOracle(): array
{
    return json_decode(
        file_get_contents(__DIR__.'/Fixtures/binary64-basic-oracle.json'),
        true,
        flags: JSON_THROW_ON_ERROR,
    );
}

it('rounds represented float operands once and classifies exceptional results independently', function (): void {
    foreach (binary64BasicOracle()['arithmetic'] as [$method, $left, $right, $expected]) {
        $a = unpack('Evalue', hex2bin($left))['value'];
        $b = unpack('Evalue', hex2bin($right))['value'];
        $context = "$method($left, $right)";
        foreach ([
            fn () => FloatMath::$method($a, $b),
            fn () => (new Number($a))->$method($b)->value,
        ] as $operation) {
            if ($expected === 'overflow') {
                expect($operation)->toThrow(NumberOverflowException::class);
            } elseif ($expected === 'division_by_zero') {
                expect($operation)->toThrow(NumberDivisionByZeroException::class);
            } else {
                $result = $operation();
                expect($result)->toBeFloat()
                    ->and(bin2hex(pack('E', $result)))->toBe($expected, $context);
            }
        }
    }
});

it('determines float integrality and parity from represented binary64 rather than decimal spelling', function (): void {
    foreach (binary64BasicOracle()['parity'] as [$bits, $expected]) {
        $value = unpack('Evalue', hex2bin($bits))['value'];
        $number = new Number($value);
        expect(NumericComparator::isIntegral($value))->toBe($expected !== null, $bits)
            ->and(NumericComparator::isEven($value))->toBe($expected === 0, $bits)
            ->and(NumericComparator::isOdd($value))->toBe($expected === 1, $bits)
            ->and($number->isIntegral())->toBe($expected !== null, $bits)
            ->and($number->isEven())->toBe($expected === 0, $bits)
            ->and($number->isOdd())->toBe($expected === 1, $bits);
    }
});

it('determines native integer parity on both sides of zero and at native limits', function (): void {
    foreach ([
        [0, true], [1, false], [-1, false], [2, true], [-2, true],
        [3, false], [-3, false], [6, true], [-6, true],
        [PHP_INT_MIN, true], [PHP_INT_MIN + 1, false],
        [PHP_INT_MAX, false], [PHP_INT_MAX - 1, true],
    ] as [$value, $even]) {
        $number = new Number($value);
        expect(NumericComparator::isIntegral($value))->toBeTrue()
            ->and(NumericComparator::isEven($value))->toBe($even)
            ->and(NumericComparator::isOdd($value))->toBe(!$even)
            ->and($number->isEven())->toBe($even)
            ->and($number->isOdd())->toBe(!$even);
    }
});
