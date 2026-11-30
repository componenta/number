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
