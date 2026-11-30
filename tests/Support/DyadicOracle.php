<?php

declare(strict_types=1);

namespace Componenta\Number\Tests\Support;

use Componenta\Number\Internal\DyadicArithmetic as D;
use Componenta\Number\Internal\UnsignedBinary as U;

/**
 * Test only: canonicalize an exact dyadic to compare its numerical value,
 * independent of whether an operation retained trailing zero bits.
 */
function canonicalDyadic(array $value): array
{
    [$sign, $bits, $exponent] = $value;
    if (!in_array($sign, [-1, 0, 1], true)
        || !is_string($bits) || preg_match('/\A(?:0|1[01]*)\z/', $bits) !== 1
        || !is_int($exponent) || (($bits === '0') !== ($sign === 0))) {
        throw new \RuntimeException('Invalid exact dyadic representation.');
    }
    if ($sign === 0) {
        return [0, '0', 0];
    }
    $coefficient = rtrim($bits, '0');

    return [$sign, $coefficient, $exponent + strlen($bits) - strlen($coefficient)];
}

function roundedBits(float $value): string
{
    // Preserve the sign even for overflow: the kernel returns a
    // signed IEEE infinity before the public API classifies the error.
    return bin2hex(pack('E', $value));
}

/** @return \Generator<int, array{mixed, mixed, string}> */
function dyadicOracleCases(string $group): \Generator
{
    $fixture = json_decode(
        file_get_contents(__DIR__.'/../Fixtures/dyadic-oracle.json'),
        true,
        flags: JSON_THROW_ON_ERROR,
    );
    $rows = $group === 'decompose' ? $fixture[$group][PHP_INT_SIZE * 8] : $fixture[$group];
    foreach ($rows as $index => $row) {
        $label = "$group/$index";
        switch ($group) {
            case 'unsigned':
                [$a, $b, $sum, $product, $comparison, $difference] = $row;
                yield [U::add($a, $b), $sum, "$label add"];
                yield [U::multiply($a, $b), $product, "$label multiply"];
                yield [U::compare($a, $b), $comparison, "$label compare"];
                yield [U::compare($b, $a), -$comparison, "$label reverse compare"];
                yield [
                    $comparison >= 0 ? U::subtract($a, $b) : U::subtract($b, $a),
                    $difference, "$label subtract",
                ];
                yield [U::trim('000'.$a), $a, "$label normalize"];
                break;
            case 'linear':
                [$a, $b, $sum, $difference] = $row;
                yield [U::add($a, $b), $sum, "$label exact sum"];
                yield [U::add($b, $a), $sum, "$label reverse sum"];
                yield [U::subtract($a, $b), $difference, "$label exact difference"];
                break;
            case 'division':
                [$numerator, $denominator, $quotient, $remainder] = $row;
                yield [U::divide($numerator, $denominator), [$quotient, $remainder], "$label exact quotient and remainder"];
                break;
            case 'decompose':
                [$kind, $input, $expected] = $row;
                $value = $kind === 'int' ? (int) $input : unpack('Evalue', hex2bin($input))['value'];
                yield [D::decompose($value), $expected, $label];
                $expected[0] = -$expected[0];
                yield [canonicalDyadic(D::negate(D::decompose($value))), $expected, "$label negate"];
                break;
            case 'sum':
                [$terms, $expected] = $row;
                yield [canonicalDyadic(D::sum($terms)), $expected, $label];
                yield [canonicalDyadic(D::sum(array_reverse($terms))), $expected, "$label reverse"];
                break;
            case 'product':
                [$a, $b, $expected] = $row;
                yield [canonicalDyadic(D::product($a, $b)), $expected, $label];
                yield [canonicalDyadic(D::product($b, $a)), $expected, "$label reverse"];
                break;
            case 'magnitude':
                [$a, $b, $expected] = $row;
                yield [D::compareMagnitude($a, $b), $expected, $label];
                yield [D::compareMagnitude($b, $a), -$expected, "$label reverse"];
                break;
            case 'productBound':
                [$a, $b, $precision, $upward, $expected] = $row;
                yield [D::productBound($a, $b, $precision, $upward), $expected, $label];
                break;
            case 'rootBound':
                [$a, $precision, $upward, $expected] = $row;
                yield [D::rootBound($a, $precision, $upward), $expected, $label];
                break;
            case 'ratio':
                [$a, $b, $expected] = $row;
                yield [roundedBits(D::quotient($a, $b)), $expected, $label];
                break;
            case 'root':
                [$a, $b, $degree, $expected] = $row;
                yield [roundedBits(D::roundedRoot($a, $b, $degree, null)), $expected, $label];
                // A deliberately inaccurate but valid hint must not change
                // a mathematically certified result. Select a small subset
                // to keep mutation testing inexpensive.
                if ($index % 17 === 0) {
                    yield [roundedBits(D::roundedRoot($a, $b, $degree, 1.0)), $expected, "$label hint"];
                }
                break;
            default:
                throw new \LogicException("Unknown dyadic oracle group: $group");
        }
    }
}

/** @return \Generator<int, array{mixed, mixed, string}> */
function binaryProductCases(): \Generator
{
    $fixture = json_decode(
        file_get_contents(__DIR__.'/../Fixtures/binary-product-oracle.json'),
        true,
        flags: JSON_THROW_ON_ERROR,
    );

    foreach ($fixture as $i => [$a, $b, $product]) {
        yield [U::multiply($a, $b), $product, "binary product/$i"];
        yield [U::multiply($b, $a), $product, "reverse binary product/$i"];
    }
}
