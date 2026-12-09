<?php

declare(strict_types=1);

use Componenta\Number\Number;
use Componenta\Number\NumberParser;

use function Componenta\Number\Tests\Support\decimalLexeme;
use function Componenta\Number\Tests\Support\floatResultBits;

require_once __DIR__.'/Support/ContractExpectations.php';

it('round-trips the native type as well as the represented value through numeric text', function (): void {
    $previous = ini_get('serialize_precision');
    try {
        foreach (['-1','0','3','17'] as $precision) {
            ini_set('serialize_precision',$precision);
            foreach ([0,1,-1,PHP_INT_MIN,PHP_INT_MAX,0.0,-0.0,1.0,-1.0,42.0,1e15,1e20,1.25,5e-324,PHP_FLOAT_MAX] as $value) {
                $text = (string)new Number($value);
                $parsed = NumberParser::parse($text);
                if (is_float($value)) {
                    expect(is_numeric($text))->toBeTrue()
                        ->and(strpbrk($text, '.eE') !== false)->toBeTrue()
                        ->and(floatResultBits((float) $text))->toBe(floatResultBits($value))
                        ->and(floatResultBits($parsed))->toBe(floatResultBits($value));
                } else {
                    expect($text)->toBe((string) $value)
                        ->and($parsed)->toBe($value);
                }
            }
        }
    } finally {
        ini_set('serialize_precision',(string)$previous);
    }
});

it('preserves the shortest decimal at asymmetric rounding cells and their adjacent binary64 values', function (): void {
    // Python repr of the exact bit patterns; decimal equality is checked
    // independently of the formatter, using two string operands.
    $vectors = [
        ['1da0000000000000', '5.426657103235053e-166'],
        ['2020000000000000', '5.966672584960166e-154'],
        ['2800000000000000', '5.075883674631299e-116'],
        ['3730000000000000', '7.174648137343064e-43'],
        ['3e70000000000000', '5.960464477539063e-8'],
        ['4580000000000000', '6.189700196426902e26'],
        ['5120000000000000', '6.070840288205404e82'],
        ['6150000000000000', '5.623642243178996e160'],
        ['7cf0000000000000', '6.386688990511104e293'],
        ['3ff0000000000001', '1.0000000000000002'],
        ['3fefffffffffffff', '0.9999999999999999'],
        ['0010000000000000', '2.2250738585072014e-308'],
        ['000fffffffffffff', '2.225073858507201e-308'],
        ['0000000000000001', '5e-324'],
        ['7fefffffffffffff', '1.7976931348623157e308'],
    ];

    $previous = ini_get('serialize_precision');
    try {
        foreach (['-1', '0', '3', '17'] as $precision) {
            ini_set('serialize_precision', $precision);
            foreach ($vectors as [$bits, $decimal]) {
                foreach ([1.0, -1.0] as $sign) {
                    $value = $sign * unpack('Evalue', hex2bin($bits))['value'];
                    $expected = $sign < 0.0 ? '-' . $decimal : $decimal;
                    $text = (string) new Number($value);
                    expect(decimalLexeme($text))->toBe(decimalLexeme($expected))
                        ->and(floatResultBits((float) $text))->toBe(floatResultBits($value))
                        ->and(floatResultBits(NumberParser::parse($text)))->toBe(floatResultBits($value));
                }
            }
            expect(ini_get('serialize_precision'))->toBe($precision);
        }
    } finally {
        ini_set('serialize_precision', (string) $previous);
    }
});

it('preserves a previous JSON error when converting a number to text', function (): void {
    $previous = ini_get('serialize_precision');
    try {
        ini_set('serialize_precision', '-1');
        json_decode('[');

        $text = (string) new Number(1.25);
        $error = json_last_error();

        expect($error)->toBe(JSON_ERROR_SYNTAX)
            ->and(decimalLexeme($text))->toBe(decimalLexeme('1.25'))
            ->and(NumberParser::parse($text))->toBe(1.25);
    } finally {
        json_decode('null');
        ini_set('serialize_precision', (string) $previous);
    }
});
