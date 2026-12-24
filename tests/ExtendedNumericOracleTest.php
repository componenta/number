<?php

declare(strict_types=1);

use Componenta\Number\Divisor;
use Componenta\Number\IntegerMath;
use Componenta\Number\NumberParser;
use Componenta\Number\NumericComparator;
use Componenta\Number\Percentage;
use Componenta\Number\Exception\NumberOverflowException;

function extendedNumberOracle(): array
{
    static $fixture;
    return $fixture ??= json_decode(
        file_get_contents(__DIR__.'/Fixtures/extended-numeric-oracle.json'),
        true,
        flags: JSON_THROW_ON_ERROR,
    );
}

it('matches independent BigInt comparison and divisibility of scaled decimals', function (): void {
    foreach (extendedNumberOracle()['decimal'] as [$a, $b, $order, $divisible]) {
        expect(NumericComparator::compareDecimal($a, $b))->toBe($order)
            ->and(NumericComparator::compareDecimal($b, $a))->toBe(-$order)
            ->and((new Divisor($b))->matches($a))->toBe($divisible);
    }
});

it('matches independent BigInt parity and native integer conversion of scaled decimals', function (): void {
    foreach (extendedNumberOracle()['decimal'] as [$a, $b, $order, $divisible, $parity, $int32, $int64]) {
        $expected = PHP_INT_SIZE === 8 ? $int64 : $int32;
        expect(NumericComparator::isIntegral($a))->toBe($parity !== null)
            ->and(NumericComparator::isEven($a))->toBe($parity === 0)
            ->and(NumericComparator::isOdd($a))->toBe($parity === 1)
            ->and(NumberParser::tryParseInt($a))->toBe($expected === null ? null : (int)$expected);
    }
});

it('rounds native integers according to an independent quotient/remainder oracle', function (): void {
    foreach (extendedNumberOracle()['rounding'][PHP_INT_SIZE*8] as [$value, $precision, $mode, $expected]) {
        $operation = static fn () => IntegerMath::round((int)$value, $precision, constant('RoundingMode::'.$mode));
        if ($expected === null) {
            expect($operation)->toThrow(NumberOverflowException::class);
        } else {
            expect($operation())->toBe((int)$expected);
        }
    }
});

it('floors percentages according to independent exact rational arithmetic', function (): void {
    foreach (extendedNumberOracle()['percentage'][PHP_INT_SIZE*8] as [$count, $percentage, $expected]) {
        expect(Percentage::floorOf((int)$count, (float)$percentage))->toBe((int)$expected);
    }
});
