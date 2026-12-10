<?php

declare(strict_types=1);

namespace Componenta\Number\Tests\Support;

use Componenta\Number\Number;
use Componenta\Number\NumericComparator;

function nativeBoundaryOracle(): array
{
    return json_decode(
        file_get_contents(__DIR__.'/../Fixtures/native-boundary-oracle.json'),
        true,
        flags: JSON_THROW_ON_ERROR,
    )[PHP_INT_SIZE * 8];
}

/** @return \Generator<int, array{mixed, mixed, string}> */
function nativeComparisonCases(): \Generator
{
    $rows = nativeBoundaryOracle()['comparison'];
    if (!is_array($rows) || $rows === []) {
        throw new \RuntimeException('Missing native comparison fixtures.');
    }
    foreach ($rows as $index => [$integer, $bits, $expected]) {
        $integer = (int) $integer;
        $floating = unpack('Evalue', hex2bin($bits))['value'];
        $label = "native comparison/$index/$integer/$bits";
        yield [NumericComparator::compareNative($integer, $floating), $expected, "$label ascending operands"];
        yield [NumericComparator::compareNative($floating, $integer), -$expected, "$label reversed operands"];
        yield [(new Number($integer))->equals($floating), $expected === 0, "$label Number equality"];
        yield [(new Number($floating))->compareTo($integer), -$expected, "$label Number ordering"];
    }
}
