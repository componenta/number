<?php
declare(strict_types=1);

use Componenta\Number\NumberParser as P;
use Componenta\Number\BaseConverter as B;
use Componenta\Number\Exception\InvalidNumberException;
use Componenta\Number\Exception\NumberOverflowException;

it('parses decimal syntax without legacy octal or coercion', function (mixed $input, int|float $expected): void {
    expect(P::parse($input))->toBe($expected);
})->with([['0755',755], ['+001',1], ["\t-42\n",-42], ['1.0',1.0], ['.5',0.5], ['1e2',100.0], [0,0], [-0.0,-0.0]]);

it('rejects malformed input', function (mixed $input): void {
    expect(P::tryParse($input))->toBeNull()
        ->and(fn () => P::parse($input))->toThrow(InvalidNumberException::class);
})->with([[null],[true],[false],[[]],[new stdClass()],[''],['1x'],['0xFF'],['1_000'],['1,2'],["42\0"],[NAN],[INF]]);

it('keeps exact integral string conversions', function (): void {
    expect(P::parseInt('1.2500e2'))->toBe(125)
        ->and(P::parseInt('-0e999999999999999999999'))->toBe(0)
        ->and(P::parseInt((string)PHP_INT_MAX))->toBe(PHP_INT_MAX)
        ->and(P::parseInt((string)PHP_INT_MIN))->toBe(PHP_INT_MIN)
        ->and(P::tryParseInt('0.1'))->toBeNull()
        ->and(P::tryParseInt(1.5))->toBeNull()
        ->and(P::tryParseInt((float)PHP_INT_MAX + 1.0))->toBeNull()
        ->and(P::tryParseInt((string)PHP_INT_MAX.'0'))->toBeNull()
        ->and(P::tryParseInt('1e999999999999999999999'))->toBeNull()
        ->and(P::tryParseInt('1e-999999999999999999999'))->toBeNull();
});

it('distinguishes native overflow from invalid syntax', function (): void {
    expect(fn () => P::parse((string)PHP_INT_MAX.'0'))->toThrow(NumberOverflowException::class)
        ->and(fn () => P::parseFloat('1e10000'))->toThrow(NumberOverflowException::class)
        ->and(fn () => P::parseFloat('1e-10000'))->toThrow(NumberOverflowException::class)
        ->and(pack('E', P::parseFloat('0e-10000')))->toBe(pack('E', 0.0))
        ->and(pack('E', P::parseFloat('5e-324')))->toBe(hex2bin('0000000000000001'));
});

it('round trips every radix and both signed integer limits', function (): void {
    foreach (range(2,36) as $radix) {
        foreach ([PHP_INT_MIN, PHP_INT_MAX, -129, -1, 0, 1, 129] as $value) {
            expect(B::parse(B::format($value,$radix),$radix))->toBe($value);
        }
    }
    expect(B::convert('-FF',16,2))->toBe('-11111111')
        ->and(B::format(35,36))->toBe('z')
        ->and(fn () => B::parse('102',2))->toThrow(InvalidNumberException::class)
        ->and(fn () => B::parse('0xFF',16))->toThrow(InvalidNumberException::class)
        ->and(fn () => B::parse('1',37))->toThrow(InvalidNumberException::class)
        ->and(fn () => B::parse((string)PHP_INT_MAX.'0',10))->toThrow(NumberOverflowException::class);
});

it('parses exact exponent and fraction forms at native limits', function (): void {
    expect(P::parseInt((string)PHP_INT_MAX.'.000e0'))->toBe(PHP_INT_MAX)
        ->and(P::parseInt((string)PHP_INT_MIN.'0e-1'))->toBe(PHP_INT_MIN)
        ->and(P::parseInt('00010000e-4'))->toBe(1)
        ->and(P::parseInt('-0.000'))->toBe(0)
        ->and(P::tryParseInt('10001e-4'))->toBeNull()
        ->and(P::tryParseInt((string)PHP_INT_MAX.'e1'))->toBeNull()
        ->and(P::tryParseInt("42\0"))->toBeNull();
});
