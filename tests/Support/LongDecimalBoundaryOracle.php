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

/** @return \Generator<int, array{string|null, string|null, string}> */
function longDecimalBoundaryCases(string $group): \Generator
{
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
