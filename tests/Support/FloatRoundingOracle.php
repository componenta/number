<?php

declare(strict_types=1);

namespace Componenta\Number\Tests\Support;

use Componenta\Number\Exception\NumberOverflowException;
use Componenta\Number\FloatMath;
use Componenta\Number\Number;

require_once __DIR__.'/ContractExpectations.php';

/** @return array{string, ?string} */
function classifyFloatRounding(callable $operation): array
{
    try {
        $value = $operation();
        if (!is_float($value) || !is_finite($value)) {
            throw new \RuntimeException('Expected a finite float after rounding.');
        }
        return ['float', bin2hex(pack('E', $value))];
    } catch (NumberOverflowException) {
        return ['overflow', null];
    }
}

/** @return \Generator<int, array{mixed, mixed, string}> */
function floatRoundingCases(string $group): \Generator
{
    $fixture = json_decode(
        file_get_contents(__DIR__.'/../Fixtures/float-rounding-oracle.json'),
        true,
        flags: JSON_THROW_ON_ERROR,
    );

    foreach ($fixture[$group] as $i => [$bits, $precision, $mode, $expected]) {
        $value = unpack('Evalue', hex2bin($bits))['value'];
        $roundingMode = constant('RoundingMode::'.$mode);
        $want = $expected === null ? ['overflow', null] : ['float', $expected];
        $label = "$group/$bits/$precision/$mode";
        yield [classifyFloatRounding(fn () => FloatMath::round($value, $precision, $roundingMode)), $want, "$label FloatMath"];

        // The value-object API must preserve the float type, including
        // integral and signed-zero results, rather than silently using int.
        if ($i % 7 === 0) {
            $number = new Number($value);
            yield [classifyFloatRounding(fn () => $number->round($precision, $roundingMode)->value), $want, "$label Number"];
            yield [floatResultBits($number->value), $bits, "$label unchanged operand"];
        }
    }
}

/** @return \Generator<int, array{mixed, mixed, string}> */
function extremePrecisionCases(): \Generator
{
    // At native minimum precision the decimal quantum exceeds the whole
    // finite float range. Directed rounding away from zero overflows;
    // all nearest modes and directed rounding toward zero preserve its sign.
    foreach ([0.0, -0.0, 5e-324, -5e-324, 1.0, -1.0, PHP_FLOAT_MAX, -PHP_FLOAT_MAX] as $value) {
        $bits = bin2hex(pack('E', $value));
        $negative = $bits[0] === '8' || $bits[0] === 'b' || $bits[0] === 'f';
        $zero = $negative ? '8000000000000000' : '0000000000000000';
        foreach (\RoundingMode::cases() as $mode) {
            $away = $value != 0.0 && ($mode === \RoundingMode::AwayFromZero
                || ($mode === \RoundingMode::PositiveInfinity && $value > 0.0)
                || ($mode === \RoundingMode::NegativeInfinity && $value < 0.0));
            $label = "extreme precision/$bits/{$mode->name}";
            yield [classifyFloatRounding(fn () => FloatMath::round($value, PHP_INT_MIN, $mode)),
                $away ? ['overflow', null] : ['float', $zero], "$label minimum"];
            yield [classifyFloatRounding(fn () => FloatMath::round($value, PHP_INT_MAX, $mode)),
                ['float', $bits], "$label maximum"];
        }
    }
}
