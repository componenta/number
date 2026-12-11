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

it('validates decimal syntax without requiring a representable magnitude', function (): void {
    // Decimal grammar permits PHP numeric whitespace, an optional sign,
    // a leading or trailing decimal point, and signed decimal exponents.
    $valid = [" \t\n\r\v\f+1.e-2\t ", '-.5', '+.5E+003', '0001', '1e999999999999999999999'];
    foreach ($valid as $literal) {
        expect(\Componenta\Number\NumericComparator::isNumeric($literal))->toBeTrue();
    }
    expect(P::parseFloat($valid[0]))->toBe(0.01)
        ->and(P::parseFloat($valid[1]))->toBe(-0.5)
        ->and(P::parseFloat($valid[2]))->toBe(500.0)
        ->and(fn () => P::parseFloat($valid[4]))->toThrow(NumberOverflowException::class);

    foreach (['.', '+.', '-.', '1e', '1e+', '1e 2', '1 2', '0x10', '1_0', "\x001", "1\x00", "\u{00a0}1", "1\u{00a0}", 'INF', 'NAN'] as $literal) {
        expect(\Componenta\Number\NumericComparator::isNumeric($literal))->toBeFalse()
            ->and(fn () => P::parseFloat($literal))->toThrow(InvalidNumberException::class)
            ->and(fn () => P::scaleDecimal($literal, '1024'))->toThrow(InvalidNumberException::class);
    }
    expect(\Componenta\Number\NumericComparator::isNumeric(INF))->toBeFalse()
        ->and(\Componenta\Number\NumericComparator::isNumeric(NAN))->toBeFalse()
        ->and(\Componenta\Number\NumericComparator::isNumeric(true))->toBeFalse();
});

it('preserves exact power-of-two decimal scaling and whole-integer rejection', function (): void {
    expect(P::scaleDecimal('1.125', '1024'))->toBe(1152.0)
        ->and(P::scaleDecimal('1.125e0', '1024'))->toBe(1152.0)
        ->and(P::scaleDecimalToInt('1.125', '1024'))->toBe(1152)
        ->and(P::scaleDecimalToInt('0.0009765625', '1024'))->toBe(1)
        ->and(fn () => P::scaleDecimalToInt('0.00097656250000000000001', '1024'))->toThrow(InvalidNumberException::class)
        ->and(fn () => P::scaleDecimal('1.0', '0'))->toThrow(InvalidNumberException::class)
        ->and(fn () => P::scaleDecimal('1.0', '01024'))->toThrow(InvalidNumberException::class)
        ->and(fn () => P::scaleDecimal('1e-1000', '1024'))->toThrow(NumberOverflowException::class)
        ->and(bin2hex(pack('E', P::scaleDecimal('-1e-1000', '1024', allowUnderflow: true))))->toBe('8000000000000000');
});

it('scales plain fractional decimals by exact powers of ten before rounding', function (): void {
    expect(P::scaleDecimal('1.001', '1000'))->toBe(1001.0)
        ->and(P::scaleDecimal("\t+1. \n", '1000'))->toBe(1000.0)
        ->and(P::scaleDecimal('-.125', '1000'))->toBe(-125.0)
        ->and(P::scaleDecimal('9007199254740.802', '1000'))->toBe(9007199254740802.0)
        ->and(P::scaleDecimal('1.001e0', '1000'))->toBe(1001.0)
        ->and(P::scaleDecimal('1', '1000'))->toBe(1000)
        ->and(P::scaleDecimal('1.001', '1001'))->toBe(1002.001)
        ->and(bin2hex(pack('E', P::scaleDecimal('-0.0', '1000'))))->toBe('8000000000000000');
});

it('preserves finite range and malformed-input contracts for decimal power scaling', function (): void {
    // Exact 5e-327 * 1000 rounds to the least positive binary64 value.
    $subnormal = '0.' . str_repeat('0', 326) . '5';
    $underflow = '-0.' . str_repeat('0', 327) . '1';
    expect(bin2hex(pack('E', P::scaleDecimal($subnormal, '1000'))))->toBe('0000000000000001')
        ->and(fn () => P::scaleDecimal($underflow, '1000'))->toThrow(NumberOverflowException::class)
        ->and(bin2hex(pack('E', P::scaleDecimal($underflow, '1000', allowUnderflow: true))))->toBe('8000000000000000')
        ->and(fn () => P::scaleDecimal(str_repeat('9', 306) . '.0', '1000'))->toThrow(NumberOverflowException::class)
        ->and(P::scaleDecimal('0.' . str_repeat('0', 1200) . '1', '1' . str_repeat('0', 1201)))->toBe(1.0);

    foreach (['.', '+.', '-.', '1. 2', "1.0\0", "\u{00a0}1.0", '1.0x'] as $literal) {
        expect(fn () => P::scaleDecimal($literal, '1000'))->toThrow(InvalidNumberException::class);
    }
});

it('preserves lexical representation when scaling by the identity factor', function (): void {
    $beyondMax = PHP_INT_SIZE === 8 ? '9223372036854775808' : '2147483648';
    $beyondBits = PHP_INT_SIZE === 8 ? '43e0000000000000' : '41e0000000000000';

    expect(P::scaleDecimal('00042', '1'))->toBe(42)
        ->and(P::scaleDecimal('-42', '1'))->toBe(-42)
        ->and(P::scaleDecimal((string) PHP_INT_MIN, '1'))->toBe(PHP_INT_MIN)
        ->and(P::scaleDecimal('42.0', '1'))->toBe(42.0)
        ->and(P::scaleDecimal('42e0', '1'))->toBe(42.0)
        ->and(bin2hex(pack('E', P::scaleDecimal($beyondMax, '1'))))->toBe($beyondBits)
        ->and(bin2hex(pack('E', P::scaleDecimal(" \t-0.0\n", '1'))))->toBe('8000000000000000')
        ->and(P::scaleDecimalToInt('1.2500e2', '1'))->toBe(125)
        ->and(fn () => P::scaleDecimalToInt('0.125', '1'))->toThrow(InvalidNumberException::class)
        ->and(fn () => P::scaleDecimalToInt($beyondMax, '1'))->toThrow(NumberOverflowException::class);
});

it('rejects invalid operand types without coercing them to integers', function (mixed $value): void {
    expect(P::tryParseInt($value))->toBeNull()
        ->and(fn () => P::parseInt($value))->toThrow(InvalidNumberException::class);
})->with([
    'null' => [null],
    'boolean true' => [true],
    'boolean false' => [false],
    'array' => [[1]],
    'object' => [new stdClass()],
]);

it('rejects scale factors outside the positive decimal integer grammar', function (string $factor): void {
    expect(fn () => P::scaleDecimal('1.25', $factor))->toThrow(InvalidNumberException::class)
        ->and(fn () => P::scaleDecimalToInt('2', $factor))->toThrow(InvalidNumberException::class);
})->with([
    'empty' => [''],
    'zero' => ['0'],
    'leading zero' => ['010'],
    'positive sign' => ['+10'],
    'negative sign' => ['-10'],
    'decimal point' => ['10.0'],
    'exponent' => ['1e1'],
    'leading space' => [' 10'],
    'trailing space' => ['10 '],
    'internal letter' => ['1x0'],
    'null byte' => ["10\0"],
]);

it('preserves both signs of exact decimal zero under general integer scaling', function (): void {
    expect(P::scaleDecimal('0', '3'))->toBe(0)
        ->and(bin2hex(pack('E', P::scaleDecimal('0.0', '3'))))->toBe('0000000000000000')
        ->and(bin2hex(pack('E', P::scaleDecimal(" \t-0.0\n", '3'))))->toBe('8000000000000000')
        ->and(bin2hex(pack('E', P::scaleDecimal('-0e99999', '3'))))->toBe('8000000000000000')
        ->and(P::scaleDecimalToInt('-0.0', '3'))->toBe(0);
});

it('rounds overflowing scaled integer lexemes to float only when required', function (): void {
    $half = PHP_INT_SIZE === 8 ? '4611686018427387904' : '1073741824';
    $expectedBits = PHP_INT_SIZE === 8 ? '43e0000000000000' : '41e0000000000000';

    expect(P::scaleDecimal('-' . $half, '2'))->toBe(PHP_INT_MIN)
        ->and(bin2hex(pack('E', P::scaleDecimal($half, '2'))))->toBe($expectedBits)
        ->and(fn () => P::scaleDecimalToInt($half, '2'))->toThrow(NumberOverflowException::class)
        ->and(fn () => P::scaleDecimal('1e308', '1024'))->toThrow(NumberOverflowException::class)
        ->and(fn () => P::scaleDecimal('1e308', '1024', allowUnderflow: true))->toThrow(NumberOverflowException::class);
});

it('rounds exact products without treating non-power factors as powers of ten or two', function (): void {
    // The expected binary64 encodings are rounded independently from exact rational products.
    foreach ([
        ['1.001', '1010', '408f98147ae147ae'],
        ['1.001', '20', '4034051eb851eb85'],
        ['1.001', '110', '405b870a3d70a3d7'],
        ['9007199254740993.0', '3', '4358000000000001'],
    ] as [$value, $factor, $bits]) {
        expect(bin2hex(pack('E', P::scaleDecimal($value, $factor))))->toBe($bits);
    }
});

it('rounds a scaled decimal near the smallest normal float before narrowing to binary64', function (): void {
    // The unscaled decimal rounds to the smallest normal float.
    // Its exact product by 1024 rounds to the predecessor of 2^-1012.
    expect(bin2hex(pack('E', P::parseFloat('2.2250738585072012e-308'))))->toBe('0010000000000000')
        ->and(bin2hex(pack('E', P::scaleDecimal('2.2250738585072012e-308', '1024'))))->toBe('00afffffffffffff')
        ->and(bin2hex(pack('E', P::scaleDecimal('-2.2250738585072012e-308', '1024'))))->toBe('80afffffffffffff');
});

