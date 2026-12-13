<?php

declare(strict_types=1);

namespace Componenta\Number\Tests\Support;

use Componenta\Number\Exception\InvalidNumberException;
use Componenta\Number\Exception\NumberOverflowException;
use Componenta\Number\Number;
use Componenta\Number\NumberParser;

function midpointParserResult(callable $operation): string
{
    try {
        $value = $operation();
        if (!is_float($value)) {
            throw new \RuntimeException('Expected a binary64 result, got ' . get_debug_type($value));
        }
        return bin2hex(pack('E', $value));
    } catch (NumberOverflowException) {
        return 'overflow';
    } catch (InvalidNumberException) {
        return 'invalid';
    }
}

/**
 * Construct the exact midpoint plus or minus one decimal unit at the
 * requested scale. The fixture coefficient has no trailing zero.
 *
 * @return array{string, int}
 */
function midpointDecimal(string $coefficient, int $scale, int $padding, int $side): array
{
    $digits = match ($side) {
        -1 => substr($coefficient, 0, -1) . ((int) substr($coefficient, -1) - 1) . str_repeat('9', $padding),
        0 => $coefficient . str_repeat('0', $padding),
        1 => $coefficient . str_repeat('0', $padding - 1) . '1',
        default => throw new \LogicException('Unknown midpoint side.'),
    };
    return [$digits, $scale - $padding];
}

/** Expand only the exponent's leading zeros, preserving the value. */
function midpointLexeme(string $sign, string $digits, int $scale, ?int $length = null): string
{
    $prefix = $sign . $digits . 'e' . ($scale < 0 ? '-' : '+');
    $magnitude = (string) abs($scale);
    if ($length !== null) {
        $magnitude = str_pad($magnitude, $length - strlen($prefix), '0', STR_PAD_LEFT);
    }
    $text = $prefix . $magnitude;
    if ($length !== null && strlen($text) !== $length) {
        throw new \LogicException('Invalid fixture lexeme length.');
    }
    return $text;
}

/** @return \Generator<int, array{string|null, string|null, string}> */
function midpointParserChecks(string $text, string $expected, string $label): \Generator
{
    yield [midpointParserResult(fn () => NumberParser::parseFloat($text)), $expected, "$label parseFloat"];
    yield [midpointParserResult(fn () => Number::from($text)->value), $expected, "$label Number::from"];
    $nullable = NumberParser::tryParseFloat($text);
    yield [$nullable === null ? null : midpointParserResult(fn () => $nullable),
        in_array($expected, ['invalid', 'overflow'], true) ? null : $expected, "$label tryParseFloat"];
    $nullable = NumberParser::tryParse($text);
    yield [$nullable === null ? null : midpointParserResult(fn () => $nullable),
        in_array($expected, ['invalid', 'overflow'], true) ? null : $expected, "$label tryParse"];
}

/**
 * Independent exact scaling witnesses. Multiplying the coefficient by an
 * integer must precede binary64 conversion, regardless of lexical length.
 *
 * @return \Generator<int, array{string, string, string}>
 */
function scaledDecimalBoundaryCases(): \Generator
{
    foreach ([19998, 19999, 20000, 20001] as $padding) {
        $zeros = str_repeat('0', $padding);
        $forms = [
            'coefficient' => '12345' . $zeros . 'e-' . $padding,
            'fraction' => '0.' . $zeros . '12345e+' . ($padding + 5),
        ];
        foreach ($forms as $form => $text) {
            foreach (['', '-'] as $sign) {
                foreach ([
                    ['3', 37035, '40e2156000000000', 'c0e2156000000000'],
                    ['1024', 12641280, '41681c8000000000', 'c1681c8000000000'],
                ] as [$factor, $integer, $positiveBits, $negativeBits]) {
                    $literal = $sign . $text;
                    $label = "scaled/$padding/$form/$sign/$factor";
                    yield [
                        midpointParserResult(fn () => NumberParser::scaleDecimal($literal, $factor)),
                        $sign === '-' ? $negativeBits : $positiveBits,
                        "$label binary64",
                    ];
                    yield [
                        (string) NumberParser::scaleDecimalToInt($literal, $factor),
                        (string) ($sign === '-' ? -$integer : $integer),
                        "$label whole integer",
                    ];
                }
            }
        }
    }

    // A short literal can produce a long exact scaled coefficient too.
    $factor = '3' . str_repeat('0', 20000);
    foreach (['' => '40e2156000000000', '-' => 'c0e2156000000000'] as $sign => $expected) {
        $literal = $sign . '12345e-20000';
        yield [
            midpointParserResult(fn () => NumberParser::scaleDecimal($literal, $factor)),
            $expected,
            "scaled/long factor/$sign binary64",
        ];
        yield [
            (string) NumberParser::scaleDecimalToInt($literal, $factor),
            $sign . '37035',
            "scaled/long factor/$sign whole integer",
        ];
    }

    // Non-power factors retain the entire explicit decimal exponent.
    foreach ([
        ['1.25e4', '40e24f8000000000', '37500'],
        ['-1.25e4', 'c0e24f8000000000', '-37500'],
    ] as [$literal, $bits, $whole]) {
        yield [
            midpointParserResult(fn () => NumberParser::scaleDecimal($literal, '3')),
            $bits,
            "scaled/positive exponent/$literal binary64",
        ];
        yield [
            (string) NumberParser::scaleDecimalToInt($literal, '3'),
            $whole,
            "scaled/positive exponent/$literal whole integer",
        ];
    }
}

/**
 * Encode the observable result type as well as its value, or the documented
 * failure category. Native integer boundaries must not be rounded through float.
 */
function scaledNativeResult(callable $operation): string
{
    try {
        $value = $operation();
        return match (true) {
            is_int($value) => 'i:' . $value,
            is_float($value) => 'f:' . bin2hex(pack('E', $value)),
            default => throw new \RuntimeException('Expected an int or binary64 result.'),
        };
    } catch (NumberOverflowException) {
        return 'overflow';
    } catch (InvalidNumberException) {
        return 'invalid';
    }
}

/** @return \Generator<int, array{string, string, string}> */
function nativeScalingCases(): \Generator
{
    // Literal results computed independently of Number. The native-width
    // cases also distinguish a valid negative minimum from positive overflow.
    $wide = PHP_INT_SIZE === 8;
    $beyondMax = $wide ? '9223372036854775808' : '2147483648';
    $beyondMaxPlusOne = $wide ? '9223372036854775809' : '2147483649';
    $half = $wide ? '4611686018427387904' : '1073741824';
    $positiveLimit = $wide ? 'f:43e0000000000000' : 'f:41e0000000000000';
    $positiveBeyond = $wide ? 'f:43e0000000000000' : 'f:41e0000000200000';
    $negativeBeyond = $wide ? 'f:c3e0000000000000' : 'f:c1e0000000200000';
    $nativeMin = 'i:' . PHP_INT_MIN;
    $nativeMax = 'i:' . PHP_INT_MAX;
    $fitOperand = $wide ? '9999999999999999' : '9999999';
    $wideOperand = $wide ? '99999999999999999' : '99999999';
    $fitProduct = $wide ? 'i:989999999999999901' : 'i:989999901';
    $wideProduct = $wide ? 'f:43e12c7bb1858bc0' : 'f:420270b014e80000';

    foreach ([
        ['12', '3', 'i:36', 'i:36'],
        ['-12', '3', 'i:-36', 'i:-36'],
        ["\t+00012\n", '3', 'i:36', 'i:36'],
        ['-0', '1024', 'i:0', 'i:0'],
        ['1x', '3', 'invalid', 'invalid'],
        ['1', (string) PHP_INT_MAX, $nativeMax, $nativeMax],
        ['1', $beyondMax, $positiveLimit, 'overflow'],
        ['-1', $beyondMax, $nativeMin, $nativeMin],
        ['0', $beyondMax, 'i:0', 'i:0'],
        ['1', $beyondMaxPlusOne, $positiveBeyond, 'overflow'],
        ['-1', $beyondMaxPlusOne, $negativeBeyond, 'overflow'],
        [$half, '2', $positiveLimit, 'overflow'],
        ['-' . $half, '2', $nativeMin, $nativeMin],
        [$fitOperand, '99', $fitProduct, $fitProduct],
        [$wideOperand, '99', $wideProduct, 'overflow'],
        ['1.5', '2', 'f:4008000000000000', 'i:3'],
        ['0.25', '3', 'f:3fe8000000000000', 'invalid'],
        ['1e2', '3', 'f:4072c00000000000', 'i:300'],
        ['12', '', 'invalid', 'invalid'],
    ] as $index => [$value, $factor, $expected, $expectedWhole]) {
        yield [
            scaledNativeResult(fn () => NumberParser::scaleDecimal($value, $factor)),
            $expected,
            "scaled/native/$index decimal",
        ];
        yield [
            scaledNativeResult(fn () => NumberParser::scaleDecimalToInt($value, $factor)),
            $expectedWhole,
            "scaled/native/$index whole",
        ];
    }
}

/**
 * Integer conversion must compare the exact decimal scale against the
 * native range before narrowing an exponent. Huge exponents do not
 * become zero, but a mathematically zero coefficient stays zero.
 *
 * @return \Generator<int, array{string|null, string|null, string}>
 */
function integerExponentBoundaryCases(): \Generator
{
    $nativeDigits = strlen((string) PHP_INT_MAX);
    $lastPower = 10 ** ($nativeDigits - 1);
    $nearMax = intdiv(PHP_INT_MAX, 10);
    $rows = [
        ['1e' . ($nativeDigits - 1), '2', 'i:' . $lastPower, 'i:' . (2 * $lastPower)],
        ['-1e' . ($nativeDigits - 1), '2', 'i:' . (-$lastPower), 'i:' . (-2 * $lastPower)],
        ['1e' . $nativeDigits, '2', 'overflow', 'overflow'],
        [(string) $nearMax . 'e1', '1', 'i:' . ($nearMax * 10), 'i:' . ($nearMax * 10)],
        [(string) ($nearMax + 1) . 'e1', '1', 'overflow', 'overflow'],
        ['1.25e+' . str_repeat('0', 1024) . '2', '3', 'i:125', 'i:375'],
        ['1e+' . PHP_INT_MAX, '1024', 'overflow', 'overflow'],
        ['1e+' . (PHP_INT_SIZE === 8 ? '9223372036854775808' : '2147483648'), '1024', 'overflow', 'overflow'],
    ];
    // These exponents exceed the integer range even before considering
    // the coefficient or factor. Positive scales overflow for every
    // nonzero coefficient; negative scales cannot produce an integer.
    foreach ([30, 309, 310, 1024, 20000] as $length) {
        $magnitude = str_repeat('9', $length);
        foreach (['1', '-1', '12345', '0', '-0'] as $coefficient) {
            $zero = $coefficient === '0' || $coefficient === '-0';
            $rows[] = [$coefficient . 'e+' . $magnitude, '1024', $zero ? 'i:0' : 'overflow', $zero ? 'i:0' : 'overflow'];
            $rows[] = [$coefficient . 'e-' . $magnitude, '1024', $zero ? 'i:0' : 'invalid', $zero ? 'i:0' : 'invalid'];
        }
    }
    foreach ($rows as $index => [$value, $factor, $expected, $expectedScaled]) {
        $label = "integer exponent/$index";
        yield [scaledNativeResult(fn () => NumberParser::parseInt($value)), $expected, "$label parseInt"];
        $nullable = NumberParser::tryParseInt($value);
        yield [$nullable === null ? null : 'i:' . $nullable,
            in_array($expected, ['invalid', 'overflow'], true) ? null : $expected, "$label tryParseInt"];
        yield [scaledNativeResult(fn () => NumberParser::scaleDecimalToInt($value, $factor)),
            $expectedScaled, "$label scaleDecimalToInt"];
    }
}

/** @return \Generator<int, array{string|null, string|null, string}> */
function longDecimalBoundaryCases(string $group): \Generator
{
    if ($group === 'scaled') {
        yield from scaledDecimalBoundaryCases();
        yield from nativeScalingCases();
        yield from integerExponentBoundaryCases();
        return;
    }
    if ($group === 'grammar') {
        foreach ([1023, 1024, 1025, 2048] as $length) {
            // None of these malformed suffixes is permitted by the
            // ASCII decimal grammar, even after thousands of digits.
            foreach (["x", "\0", 'e+', 'e-', '_1', ' 1', '.1.2', "\u{00a0}", "\u{0661}"] as $i => $suffix) {
                $text = '1.' . str_repeat('0', $length - 2 - strlen($suffix)) . $suffix;
                yield from midpointParserChecks($text, 'invalid', "grammar/$length/$i");
            }
        }
        foreach (['', '-'] as $sign) {
            foreach ([1025, 20000] as $length) {
                $zero = $sign . '0.' . str_repeat('0', $length) . 'e' . str_repeat('9', $length);
                yield from midpointParserChecks($zero, $sign === '-' ? '8000000000000000' : '0000000000000000', "huge exponent zero/$sign/$length");
                foreach (['+', '-'] as $direction) {
                    $huge = $sign . '1.0e' . $direction . str_repeat('9', $length);
                    yield from midpointParserChecks($huge, 'overflow', "huge exponent/$sign/$direction/$length");
                }
            }
        }
        return;
    }

    $fixture = json_decode(
        file_get_contents(__DIR__.'/../Fixtures/decimal-midpoint-oracle.json'),
        true,
        flags: JSON_THROW_ON_ERROR,
    );
    foreach ($fixture as $index => $row) {
        $coefficient = $row['coefficient'];
        $scale = $row['scale'];
        foreach ([-1, 0, 1] as $side) {
            foreach (['+', '-'] as $sign) {
                $expected = $row['expected'][$side + 1];
                if ($sign === '-' && $expected !== 'overflow') {
                    $expected = dechex(hexdec($expected[0]) ^ 8) . substr($expected, 1);
                }
                $label = "$group/$index/$side/$sign";
                if ($group === 'length') {
                    foreach ([1023, 1024, 1025] as $length) {
                        [$digits, $order] = midpointDecimal($coefficient, $scale, $length - strlen($coefficient) - 16, $side);
                        $text = midpointLexeme($sign, $digits, $order, $length);
                        yield from midpointParserChecks($text, $expected, "$label/$length bytes");
                    }
                } elseif ($group === 'significant') {
                    foreach ([799, 800, 801, 802, 2048, 4096] as $length) {
                        [$digits, $order] = midpointDecimal($coefficient, $scale, $length - strlen($coefficient), $side);
                        // Force the long path without adding significant
                        // digits or changing the exponent's value.
                        $text = midpointLexeme($sign, $digits, $order, $length <= 802 ? 1030 : null);
                        yield from midpointParserChecks($text, $expected, "$label/$length digits");
                    }
                } elseif ($group === 'compensated') {
                    foreach ([1024, 20000] as $zeros) {
                        [$digits, $order] = midpointDecimal($coefficient, $scale, 1, $side);
                        $text = $sign . '.' . str_repeat('0', $zeros) . $digits . 'e+' . ($zeros + strlen($digits) + $order);
                        yield from midpointParserChecks($text, $expected, "$label/$zeros leading fraction zeros");
                    }
                } else {
                    throw new \LogicException('Unknown decimal midpoint group.');
                }
            }
        }
    }
}
