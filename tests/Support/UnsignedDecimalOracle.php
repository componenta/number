<?php

declare(strict_types=1);

namespace Componenta\Number\Tests\Support;

use Componenta\Number\Internal\UnsignedDecimal as D;

/** @return \Generator<int, array{mixed, mixed, string}> */
function unsignedDecimalCases(string $group): \Generator
{
    $fixture = json_decode(
        file_get_contents(__DIR__.'/../Fixtures/unsigned-decimal-oracle.json'),
        true,
        flags: JSON_THROW_ON_ERROR,
    );
    foreach ($fixture[$group] as $index => $row) {
        $label = "$group/$index";
        switch ($group) {
            case 'arithmetic':
                [$a, $b, $sum, $order, $difference] = $row;
                yield [D::add($a, $b), $sum, "$label add"];
                yield [D::add($b, $a), $sum, "$label reverse add"];
                yield [D::compare($a, $b), $order, "$label compare"];
                yield [D::compare($b, $a), -$order, "$label reverse compare"];
                yield [
                    $order >= 0 ? D::subtract($a, $b) : D::subtract($b, $a),
                    $difference, "$label subtract",
                ];
                break;
            case 'products':
                [$left, $right, $expected] = $row;
                yield [D::multiply($left, $right), $expected, "$label exact product"];
                yield [D::multiply($right, $left), $expected, "$label reverse product"];
                break;
            case 'factors':
                [$value, $factor, $limit, $count, $quotient] = $row;
                yield [D::factorOut($value, $factor, $limit), [$count, $quotient], $label];
                break;
            case 'division':
            case 'correction':
                [$numerator, $denominator, $expected] = $row;
                yield [D::isDivisible($numerator, $denominator), $expected, $label];
                break;
            default:
                throw new \LogicException("Unknown decimal integer oracle group: $group");
        }
    }
}
