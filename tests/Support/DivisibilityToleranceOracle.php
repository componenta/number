<?php

declare(strict_types=1);

namespace Componenta\Number\Tests\Support;

use Componenta\Number\Divisor;

/** @return \Generator<int, array{bool, bool, string}> */
function divisibilityToleranceCases(string $precision): \Generator
{
    $fixture = json_decode(
        file_get_contents(__DIR__.'/../Fixtures/divisibility-tolerance-oracle.json'),
        true,
        flags: JSON_THROW_ON_ERROR,
    );
    $previous = ini_get('serialize_precision');
    try {
        ini_set('serialize_precision', $precision);
        foreach ($fixture as $index => [$kind, $input, $valueBits, $strict, $approximate, $label]) {
            $divisor = $kind === 'float' ? unpack('Evalue', hex2bin($input))['value'] : $input;
            $value = unpack('Evalue', hex2bin($valueBits))['value'];
            $constraint = new Divisor($divisor);
            foreach ([$value, -$value] as $signed) {
                yield [$constraint->matches($signed), $strict, "$index/$label strict"];
                yield [$constraint->matchesApproximately($signed), $approximate, "$index/$label approximate"];
            }
        }
    } finally {
        ini_set('serialize_precision', (string) $previous);
    }
}


/** @return array<string, array{int|float|string, float, bool, bool, bool}> */
function roundedDivisibilityVectors(): array
{
    return [
        // Binary64 rounding of an actual fractional quotient can hide its remainder.
        // These are intentional compatibility outcomes, not exact divisibility.
        'fraction lost when rounding quotient' => [3.0, 13510798882111490.0, false, false, true],
        'rounded product reconstructs input' => [1.7833960000000006e238, 8.995725689874364e246, false, false, true],
        // The following decimal representations are not exactly divisible by 7.
        'quotient bound inclusive' => [7.0, 63050394783186944.0, false, true, true],
        'quotient beyond bound' => [7.0, 126100789566373888.0, false, false, false],
        'exact decimal match beyond bound' => [1.0, 18014398509481984.0, true, true, true],
        'native float tolerance inside' => [0.1, 0.3000000000000001, false, true, true],
        'relative upper outside' => [1.0, 1.000000000000002, false, false, false],
        'relative lower inclusive' => [1.0, 0.9999999999999982, false, true, true],
        // Four and five binary64 ulps above 2^20 straddle the absolute 1e-9 cap.
        'absolute upper inside' => [1.0, 1048576.000000001, false, true, true],
        'absolute upper outside' => [1.0, 1048576.0000000012, false, false, false],
        'nonzero near zero' => [1.0, 1.0e-16, false, false, false],
        'exact zero' => [1.0, 0.0, true, true, true],
        'quotient underflow' => [1.0e308, 1.0e-308, false, false, false],
        'quotient overflow' => ['3e-308', 1.0e308, false, false, false],
        'divisor conversion overflow' => ['1e10000', 1.0, false, false, false],
        'divisor conversion underflow' => ['3e-10000', 1.0, false, false, false],
        'exact match despite divisor conversion underflow' => ['1e-10000', 1.0, true, true, true],
        'lossy exact divisor conversion' => ['9007199254740993', 9007199254740992.0, false, false, false],
    ];
}

/** @return \Generator<int, array{bool, bool, string}> */
function roundedDivisibilityCases(int|float|string $divisor, float $value, bool $exact, bool $strict, bool $rounded): \Generator
{
    $negative = is_string($divisor) ? '-' . $divisor : -$divisor;
    foreach ([$divisor, $negative] as $d) {
        $constraint = new Divisor($d);
        foreach ([$value, -$value] as $candidate) {
            $label = (string) $d . '/' . bin2hex(pack('E', $candidate));
            yield [$constraint->matches($candidate), $exact, "$label exact"];
            yield [$constraint->matchesApproximately($candidate), $strict, "$label strict"];
            yield [$constraint->matchesApproximately($candidate, useRoundedQuotient: true), $rounded, "$label rounded"];
        }
    }
}
