<?php

declare(strict_types=1);

namespace Componenta\Number\Tests\Support;

use Componenta\Number\Percentage;

/** @return \Generator<int, array{mixed, mixed, string}> */
function percentageFloorCases(string $group, string $precision): \Generator
{
    $fixture = json_decode(
        file_get_contents(__DIR__.'/../Fixtures/percentage-floor-oracle.json'),
        true,
        flags: JSON_THROW_ON_ERROR,
    )[PHP_INT_SIZE * 8];

    $previous = ini_get('serialize_precision');
    try {
        ini_set('serialize_precision', $precision);
        foreach ($fixture[$group] as [$count, $bits, $expected]) {
            $percentage = unpack('Evalue', hex2bin($bits))['value'];
            $label = "$group/$precision/$count/$bits";
            yield [Percentage::floorOf((int) $count, $percentage), (int) $expected, $label];
        }
        yield [ini_get('serialize_precision'), $precision, 'ambient precision unchanged'];
    } finally {
        ini_set('serialize_precision', (string) $previous);
    }
}
