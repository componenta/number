<?php

declare(strict_types=1);

use Componenta\Number\BaseConverter;
use Componenta\Number\Exception\InvalidNumberException;
use Componenta\Number\Exception\NumberOverflowException;
use Componenta\Number\IntegerMath;

function nativeContractOracle(): array
{
    static $fixture;
    return $fixture ??= json_decode(
        file_get_contents(__DIR__.'/Fixtures/native-contract-oracle.json'),
        true,
        flags: JSON_THROW_ON_ERROR,
    )[PHP_INT_SIZE * 8];
}

it('formats and parses every radix against independent BigInt strings rather than a reciprocal round trip', function (): void {
    foreach (nativeContractOracle()['radix'] as [$radix, $target, $number, $canonical, $input, $converted, $expected]) {
        if ($expected === null) {
            expect(fn () => BaseConverter::parse($input, $radix))->toThrow(NumberOverflowException::class)
                ->and(fn () => BaseConverter::convert($input, $radix, $target))->toThrow(NumberOverflowException::class);
            continue;
        }
        $value = (int) $number;
        expect(BaseConverter::format($value, $radix))->toBe($canonical)
            ->and(BaseConverter::parse($canonical, $radix))->toBe($value)
            ->and(BaseConverter::parse($input, $radix))->toBe($value)
            ->and(BaseConverter::convert($input, $radix, $target))->toBe($converted);
    }
});

it('validates the complete radix lexeme before reporting an arithmetic overflow', function (): void {
    foreach (range(2, 36) as $radix) {
        $prefix = str_repeat('1', PHP_INT_SIZE * 8 + 1);
        $invalid = $radix === 36 ? '!' : '0123456789abcdefghijklmnopqrstuvwxyz'[$radix];
        expect(fn () => BaseConverter::parse($prefix . $invalid, $radix))->toThrow(InvalidNumberException::class)
            ->and(fn () => BaseConverter::parse('-' . $prefix . $invalid, $radix))->toThrow(InvalidNumberException::class)
            ->and(fn () => BaseConverter::parse($prefix, $radix))->toThrow(NumberOverflowException::class);
    }
    // Invalid target radix takes precedence over the overflowing source.
    expect(fn () => BaseConverter::convert(str_repeat('1', PHP_INT_SIZE * 8 + 1), 2, 1))
        ->toThrow(InvalidNumberException::class);
});

it('matches arbitrary precision gcd and lcm including signed native limits', function (): void {
    foreach (nativeContractOracle()['arithmetic'] as [$a, $b, $gcd, $lcm]) {
        foreach (['gcd' => $gcd, 'lcm' => $lcm] as $method => $expected) {
            $operation = static fn () => IntegerMath::$method((int) $a, (int) $b);
            if ($expected === null) {
                expect($operation)->toThrow(NumberOverflowException::class);
            } else {
                expect($operation())->toBe((int) $expected);
            }
        }
    }
    expect(IntegerMath::abs(-1))->toBe(1)
        ->and(IntegerMath::abs(0))->toBe(0)
        ->and(IntegerMath::negate(1))->toBe(-1)
        ->and(IntegerMath::negate(-1))->toBe(1);
});

it('matches exact powers, factorials and Fibonacci numbers independently of native overflow', function (): void {
    foreach (nativeContractOracle()['powers'] as [$base, $exponent, $expected]) {
        $operation = static fn () => IntegerMath::checkedPower((int) $base, $exponent);
        if ($expected === null) {
            expect($operation)->toThrow(NumberOverflowException::class);
        } else {
            expect($operation())->toBe((int) $expected);
        }
    }
    foreach (nativeContractOracle()['sequences'] as [$index, $factorial, $fibonacci]) {
        foreach (['factorial' => $factorial, 'fibonacci' => $fibonacci] as $method => $expected) {
            $operation = static fn () => IntegerMath::$method($index);
            if ($expected === null) {
                expect($operation)->toThrow(NumberOverflowException::class);
            } else {
                expect($operation())->toBe((int) $expected);
            }
        }
    }
});
