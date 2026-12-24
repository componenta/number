<?php

declare(strict_types=1);

namespace Componenta\Number\Tests\Support;

use Componenta\Number\Exception\NumberDomainException;
use Componenta\Number\Exception\NumberOverflowException;
use Componenta\Number\FloatMath;
use Componenta\Number\Internal\Binary64Arithmetic;
use Componenta\Number\Internal\DyadicArithmetic;
use Componenta\Number\Number;
use Componenta\Number\NumberParser;
use Componenta\Number\NumericComparator;

/** @return \Generator<int, array{mixed, mixed, string}> */
function precisionComparisonCases(): \Generator
{
    // All values are mathematically ordered by construction, including
    // decimal strings that cannot be represented by native floats.
    $ordered = ['-1e9999', -PHP_FLOAT_MAX, -1.0, '-0.00e999', '1e-10000', 1, '1e10000'];
    foreach ($ordered as $i => $left) {
        foreach ($ordered as $j => $right) {
            yield [NumericComparator::tryCompareDecimal($left, $right), $i <=> $j, "comparison/$i/$j"];
        }
    }

    foreach ([['0.30', 0.3], ['-0', -0.0], ['100e-2', 1], ['-12.5', -12.5]] as $i => [$left, $right]) {
        yield [NumericComparator::tryCompareDecimal($left, $right), 0, "equivalent/$i"];
        yield [NumericComparator::tryCompareDecimal($right, $left), 0, "equivalent/$i/reverse"];
    }

    foreach ([null, false, true, [], new \stdClass(), INF, -INF, NAN, '1e+', "1\0"] as $i => $invalid) {
        yield [NumericComparator::tryCompareDecimal($invalid, 1), null, "invalid/$i/left"];
        yield [NumericComparator::tryCompareDecimal(1, $invalid), null, "invalid/$i/right"];
    }
}

/** Assert that a public floating-point result retains its type as well as its bits. */
function precisionFloatBits(mixed $value): string
{
    if (!is_float($value)) {
        throw new \RuntimeException('Expected a binary64 result, got ' . get_debug_type($value));
    }

    return bin2hex(pack('E', $value));
}

/** Classify only the documented range exception; all other errors must fail the test. */
function precisionParserResult(callable $operation): string
{
    try {
        return precisionFloatBits($operation());
    } catch (NumberOverflowException) {
        return 'overflow';
    }
}

/** @return \Generator<int, array{mixed, mixed, string}> */
function precisionDecimalMidpointCases(): \Generator
{
    // Exact decimal coefficients from independent integer arithmetic:
    // 2^-1075 = 5^1075 * 10^-1075;
    // (2^53-1)*2^-1075 is the largest-subnormal/minimum-normal midpoint;
    // (2^54-1)*2^970 is the maximum-finite/infinity midpoint.
    // The zero result is an error for a nonzero strict parser input.
    $vectors = [
        ['24703282292062327208828439643411068618252990130716238221279284125033775363510437593264991818081799618989828234772285886546332835517796989819938739800539093906315035659515570226392290858392449105184435931802849936536152500319370457678249219365623669863658480757001585769269903706311928279558551332927834338409351978015531246597263579574622766465272827220056374006485499977096599470454020828166226237857393450736339007967761930577506740176324673600968951340535537458516661134223766678604162159680461914467291840300530057530849048765391711386591646239524912623653881879636239373280423891018672348497668235089863388587925628302755995657524455507255189313690836254779186948667994968324049705821028513185451396213837722826145437693412532098591327667236328125', -1075, ['overflow', 'overflow', '0000000000000001']],
        ['222507385850720113605740979670913197593481954635164564802342610972482222202107694551652952390813508791414915891303962110687008643869459464552765720740782062174337998814106326732925355228688137214901298112245145188984905722230728525513315575501591439747639798341180199932396254828901710708185069063066665599493827577257201576306269066333264756530000924588831643303777979186961204949739037782970490505108060994073026293712895895000358379996720725430436028407889577179615094551674824347103070260914462157228988025818254518032570701886087211312807951223342628836862232150377566662250398253433597456888442390026549819838548794829220689472168983109969836584681402285424333066033985088644580400103493397042756718644338377048603786162277173854562306587467901408672332763671875', -1075, ['000fffffffffffff', '0010000000000000', '0010000000000000']],
        ['179769313486231580793728971405303415079934132710037826936173778980444968292764750946649017977587207096330286416692887910946555547851940402630657488671505820681908902000708383676273854845817711531764475730270069855571366959622842914819860834936475292719074168444365510704342711559699508093042880177904174497792', 0, ['7fefffffffffffff', 'overflow', 'overflow']],
    ];

    foreach ($vectors as $row => [$coefficient, $scale, $expected]) {
        // Each stored coefficient ends in a nonzero decimal digit.
        $previous = substr($coefficient, 0, -1) . ((int) substr($coefficient, -1) - 1);
        foreach ([0, 1100] as $padding) {
            $zeros = str_repeat('0', $padding);
            $nines = str_repeat('9', $padding + 1);
            $digits = [$previous . $nines, $coefficient . $zeros . '0', $coefficient . $zeros . '1'];
            foreach ($digits as $i => $decimal) {
                foreach (['', '-'] as $sign) {
                    $input = $sign . $decimal . 'e' . ($scale - $padding - 1);
                    // The padding does not change the decimal number. Test
                    // both sides of the short/long parser dispatch boundary.
                    $spellings = $padding === 0
                        ? [$input, str_pad($input, 1024, ' ', STR_PAD_LEFT), str_pad($input, 1025, ' ', STR_PAD_LEFT)]
                        : [$input];
                    foreach ($spellings as $text) {
                        $bits = $expected[$i];
                        if ($bits !== 'overflow' && $sign === '-') {
                            $bits = dechex(hexdec($bits[0]) ^ 8) . substr($bits, 1);
                        }
                        $label = "decimal midpoint/$row/$i/$sign/" . strlen($text);
                        yield [precisionParserResult(fn () => NumberParser::parseFloat($text)), $bits, "$label parseFloat"];
                        yield [precisionParserResult(fn () => Number::from($text)->value), $bits, "$label Number::from"];
                        $nullable = NumberParser::tryParseFloat($text);
                        yield [
                            $nullable === null ? null : precisionFloatBits($nullable),
                            $bits === 'overflow' ? null : $bits,
                            "$label tryParseFloat",
                        ];
                    }
                }
            }
        }
    }
}

/** @return \Generator<int, array{mixed, mixed, string}> */
function precisionRootEstimateCases(): \Generator
{
    // The exact square/cube root of (3 * 5^degree * 2^(k*degree))/3
    // is 5 * 2^k. No production arithmetic determines the expected root.
    foreach ([2, 3] as $degree) {
        foreach ([-1074, -1025, -3, 0, 1021] as $k) {
            $numerator = [1, decbin(3 * 5 ** $degree), $k * $degree];
            $denominator = [1, '11', 0];
            $expected = 5.0 * 2.0 ** $k;
            $ulp = 2.0 ** max(-1074, $k - 50);
            $hints = [
                null, -1.0, NAN, INF, -INF, 0.0, PHP_FLOAT_MAX, $expected,
                $expected - $ulp, $expected + $ulp,
                $expected - 2 * $ulp, $expected + 2 * $ulp,
                $expected - 4 * $ulp, $expected + 4 * $ulp,
            ];
            foreach ($hints as $i => $hint) {
                yield [
                    precisionFloatBits(DyadicArithmetic::roundedRoot($numerator, $denominator, $degree, $hint)),
                    precisionFloatBits($expected),
                    "root estimate/$degree/$k/$i",
                ];
            }
        }
    }
}

/** @return \Generator<int, array{mixed, mixed, string}> */
function precisionRootMidpointCases(): \Generator
{
    // BigInt construction: numerator = 96 * (2*q+1)^degree + delta,
    // denominator = 3, scale = (outputScale-1)*degree-5.
    // delta in {-1,0,1} brackets the exact midpoint. Expected binary64
    // is q or q+1 times 2^outputScale, choosing even q at a tie.
    $vectors = [
        [2, '1011111', -2155, '0000000000000000', '0000000000000000', '0000000000000001'],
        [2, '1100000', -2155, '0000000000000000', '0000000000000000', '0000000000000001'],
        [2, '1100001', -2155, '0000000000000001', '0000000000000000', '0000000000000001'],
        [3, '1011111', -3230, '0000000000000000', '0000000000000000', '0000000000000001'],
        [3, '1100000', -3230, '0000000000000000', '0000000000000000', '0000000000000001'],
        [3, '1100001', -3230, '0000000000000001', '0000000000000000', '0000000000000001'],
        [2, '1101011111', -2155, '0000000000000001', '0000000000000001', '0000000000000002'],
        [2, '1101100000', -2155, '0000000000000002', '0000000000000001', '0000000000000002'],
        [2, '1101100001', -2155, '0000000000000002', '0000000000000001', '0000000000000002'],
        [3, '101000011111', -3230, '0000000000000001', '0000000000000001', '0000000000000002'],
        [3, '101000100000', -3230, '0000000000000002', '0000000000000001', '0000000000000002'],
        [3, '101000100001', -3230, '0000000000000002', '0000000000000001', '0000000000000002'],
        [2, '11000000000000000000000000000000000000000000000000001100000000000000000000000000000000000000000000000000001011111', -111, '3ff0000000000000', '3ff0000000000000', '3ff0000000000001'],
        [2, '11000000000000000000000000000000000000000000000000001100000000000000000000000000000000000000000000000000001100000', -111, '3ff0000000000000', '3ff0000000000000', '3ff0000000000001'],
        [2, '11000000000000000000000000000000000000000000000000001100000000000000000000000000000000000000000000000000001100001', -111, '3ff0000000000001', '3ff0000000000000', '3ff0000000000001'],
        [3, '1100000000000000000000000000000000000000000000000001001000000000000000000000000000000000000000000000000010010000000000000000000000000000000000000000000000000001011111', -164, '3ff0000000000000', '3ff0000000000000', '3ff0000000000001'],
        [3, '1100000000000000000000000000000000000000000000000001001000000000000000000000000000000000000000000000000010010000000000000000000000000000000000000000000000000001100000', -164, '3ff0000000000000', '3ff0000000000000', '3ff0000000000001'],
        [3, '1100000000000000000000000000000000000000000000000001001000000000000000000000000000000000000000000000000010010000000000000000000000000000000000000000000000000001100001', -164, '3ff0000000000001', '3ff0000000000000', '3ff0000000000001'],
        [2, '11000000000000000000000000000000000000000000000000100100000000000000000000000000000000000000000000000001101011111', -111, '3ff0000000000001', '3ff0000000000001', '3ff0000000000002'],
        [2, '11000000000000000000000000000000000000000000000000100100000000000000000000000000000000000000000000000001101100000', -111, '3ff0000000000002', '3ff0000000000001', '3ff0000000000002'],
        [2, '11000000000000000000000000000000000000000000000000100100000000000000000000000000000000000000000000000001101100001', -111, '3ff0000000000002', '3ff0000000000001', '3ff0000000000002'],
        [3, '1100000000000000000000000000000000000000000000000011011000000000000000000000000000000000000000000000010100010000000000000000000000000000000000000000000000101000011111', -164, '3ff0000000000001', '3ff0000000000001', '3ff0000000000002'],
        [3, '1100000000000000000000000000000000000000000000000011011000000000000000000000000000000000000000000000010100010000000000000000000000000000000000000000000000101000100000', -164, '3ff0000000000002', '3ff0000000000001', '3ff0000000000002'],
        [3, '1100000000000000000000000000000000000000000000000011011000000000000000000000000000000000000000000000010100010000000000000000000000000000000000000000000000101000100001', -164, '3ff0000000000002', '3ff0000000000001', '3ff0000000000002'],
        [2, '1011111111111111111111111111111111111111111111111111101000000000000000000000000000000000000000000000000000001011111', 1935, '7fefffffffffffff', '7fefffffffffffff', '7ff0000000000000'],
        [2, '1011111111111111111111111111111111111111111111111111101000000000000000000000000000000000000000000000000000001100000', 1935, '7ff0000000000000', '7fefffffffffffff', '7ff0000000000000'],
        [2, '1011111111111111111111111111111111111111111111111111101000000000000000000000000000000000000000000000000000001100001', 1935, '7ff0000000000000', '7fefffffffffffff', '7ff0000000000000'],
        [3, '1011111111111111111111111111111111111111111111111111011100000000000000000000000000000000000000000000000000100011111111111111111111111111111111111111111111111111110011111', 2905, '7fefffffffffffff', '7fefffffffffffff', '7ff0000000000000'],
        [3, '1011111111111111111111111111111111111111111111111111011100000000000000000000000000000000000000000000000000100011111111111111111111111111111111111111111111111111110100000', 2905, '7ff0000000000000', '7fefffffffffffff', '7ff0000000000000'],
        [3, '1011111111111111111111111111111111111111111111111111011100000000000000000000000000000000000000000000000000100011111111111111111111111111111111111111111111111111110100001', 2905, '7ff0000000000000', '7fefffffffffffff', '7ff0000000000000'],
    ];

    foreach ($vectors as $row => [$degree, $bits, $scale, $expected, $lower, $upper]) {
        $numerator = [1, $bits, $scale];
        $denominator = [1, '11', 0];
        $lowHint = unpack('Evalue', hex2bin($lower))['value'];
        $highHint = unpack('Evalue', hex2bin($upper))['value'];
        foreach ([null, $lowHint, $highHint] as $i => $hint) {
            yield [
                precisionFloatBits(DyadicArithmetic::roundedRoot($numerator, $denominator, $degree, $hint)),
                $expected,
                "root midpoint/$row/$i",
            ];
        }
    }
}

/** @return list<array{string, string, string}> */
function precisionPowerVectors(): array
{
    // Independently certified with outward Decimal ln/exp intervals over
    // exact binary64 operands. Both bounds round to the same binary64.
    return array_merge([
        // Adjacent exponents from the independent midpoint probe. Small
        // changes cross actual rounding cells, not merely an epsilon.
        ['0000000000000001', '3bf6022c3c3aa5e4', '3ff0000000000000'],
        ['0000000000000001', '3bf6022c3c3aa5e5', '3fefffffffffffff'],
        ['0000000000000001', 'bc06022c3c3aa5e5', '3ff0000000000001'],
        ['0000000000000001', 'bc06022c3c3aa5e4', '3ff0000000000000'],
        ['7fefffffffffffff', 'bbf71547652b82ff', '3fefffffffffffff'],
        ['7fefffffffffffff', 'bbf71547652b82fe', '3ff0000000000000'],
        ['7fefffffffffffff', '3c071547652b82fd', '3ff0000000000000'],
        ['7fefffffffffffff', '3c071547652b82fe', '3ff0000000000001'],
        ['7fefffffffffffff', 'bff0cc0000000001', '0000000000000000'],
        ['7fefffffffffffff', 'bff0cc0000000000', '0000000000000001'],
        ['7fefffffffffffff', 'bfeff00000000001', '000ffffffffffe9e'],
        ['7fefffffffffffff', 'bfeff00000000000', '0010000000000000'],
        ['3fe8000000000000', '3cabcef8480d09d2', '3ff0000000000000'],
        ['3fe8000000000000', '3cabcef8480d09d3', '3fefffffffffffff'],
        ['3fe8000000000000', 'bcbbcef8480d09d3', '3ff0000000000001'],
        ['3fe8000000000000', 'bcbbcef8480d09d2', '3ff0000000000000'],
        ['3fefffffffffffff', '4330000000000001', '3fe368b2fc6f9609'],
        ['3fefffffffffffff', 'c330000000000001', '3ffa61298e1e069d'],
        ['3fefffffffffffff', '3eb0000000000000', '3ff0000000000000'],
        ['3fefffffffffffff', 'beb0000000000000', '3ff0000000000000'],
        ['3ff0000000000001', '4330000000000001', '4005bf0a8b14576a'],
        ['3ff0000000000001', 'c330000000000001', '3fd78b56362cef37'],
        ['3ff0000000000001', '3eb0000000000000', '3ff0000000000000'],
        ['3ff0000000000001', 'beb0000000000000', '3ff0000000000000'],
        ['0000000000000001', '3bf0000000000000', '3ff0000000000000'],
        ['0000000000000001', 'bbf0000000000000', '3ff0000000000000'],
        ['0000000000000001', '3c00000000000000', '3fefffffffffffff'],
        ['0000000000000001', 'bc00000000000000', '3ff0000000000000'],
        ['0000000000000001', '3c10000000000000', '3fefffffffffffff'],
        ['0000000000000001', 'bc10000000000000', '3ff0000000000001'],
        ['7fefffffffffffff', '3bf0000000000000', '3ff0000000000000'],
        ['7fefffffffffffff', 'bbf0000000000000', '3ff0000000000000'],
        ['7fefffffffffffff', '3c00000000000000', '3ff0000000000000'],
        ['7fefffffffffffff', 'bc00000000000000', '3fefffffffffffff'],
        ['7fefffffffffffff', '3c10000000000000', '3ff0000000000001'],
        ['7fefffffffffffff', 'bc10000000000000', '3fefffffffffffff'],
        ['3f847ae147ae147b', '3fc0000000000000', '3fe1feb33c1c381e'],
        ['401c000000000000', 'bfe4000000000000', '3fd2f77f2875802c'],
        ['4002666666666666', '3ff2000000000000', '40046b4187aad925'],
        ['3ff0000a7c5ac472', '40d6e83000000000', '3ff43ad1e606ec8f'],
        ['3fefffeb074a771d', 'c0d6e83000000000', '3ff43ad50225ad8e'],
        ['3fdfffffffffffff', 'bfe8000000000000', '3ffae89f995ad3ae'],
        ['3ff0000000000001', '43b0000000000000', '57041c7a8814be19'],
        ['3fefffffffffffff', '43b0000000000000', '34642eb9f39afae3'],
    ], json_decode(
        file_get_contents(__DIR__ . '/../Fixtures/power-near-one-oracle.json'),
        true,
        flags: JSON_THROW_ON_ERROR,
    ));
}

/** @return \Generator<int, array{mixed, mixed, string}> */
function precisionPowerCases(string $baseBits, string $exponentBits, string $expected): \Generator
{
    $base = unpack('Evalue', hex2bin($baseBits))['value'];
    $exponent = unpack('Evalue', hex2bin($exponentBits))['value'];
    yield [precisionFloatBits(FloatMath::power($base, $exponent)), $expected, "power/$baseBits/$exponentBits"];
    yield [precisionFloatBits((new Number($base))->power($exponent)->value), $expected, "Number::power/$baseBits/$exponentBits"];
}


/** @return \Generator<int, array{mixed, mixed, string}> */
function integerRepresentabilityCases(): \Generator
{
    // An integer with k significant binary positions is representable
    // exactly iff it is divisible by 2^max(0,k-53). This does not depend
    // on native float casts or on the production round-trip test.
    $values = [0, 1, 2, 3, PHP_INT_MIN + 1, PHP_INT_MAX - 1, PHP_INT_MAX];
    for ($bit = 1; $bit < PHP_INT_SIZE * 8 - 1; ++$bit) {
        $center = 1 << $bit;
        $spacing = 1 << max(0, $bit - 52);
        foreach ([-$spacing, -1, 0, 1, $spacing] as $offset) {
            $magnitude = $center + $offset;
            $values[] = $magnitude;
            $values[] = -$magnitude;
        }
    }
    foreach (array_unique($values) as $integer) {
        $magnitude = abs($integer);
        $spacing = 1 << max(0, strlen(decbin($magnitude)) - 53);
        $expected = $magnitude % $spacing !== 0;
        yield [Binary64Arithmetic::losesIntegerPrecision($integer), $expected, "integer precision/$integer"];
    }
    // The asymmetric signed minimum is itself a power of two.
    yield [Binary64Arithmetic::losesIntegerPrecision(PHP_INT_MIN), false, 'integer precision/native minimum'];
    foreach ([-PHP_FLOAT_MAX, -1.0, -0.0, 0.0, 5e-324, 1.0, PHP_FLOAT_MAX] as $value) {
        yield [Binary64Arithmetic::losesIntegerPrecision($value), false, 'already binary64'];
    }
}

/** @return \Generator<int, array{mixed, mixed, string}> */
function quotientToleranceKernelCases(): \Generator
{
    // The exact ratios are 9/8 and 7/8. Their distance from the
    // positive integer candidate 1 is 1/8. These cases isolate each
    // inclusive inequality and the max(1, quotient) relative scale.
    $unit = 0.125;
    $below = $unit - 2.0 ** -56;
    $rows = [
        [9.0, 8.0, $unit, $unit, 1.125, true],
        [9.0, 8.0, $below, $unit, 1.125, false],
        [9.0, 8.0, $unit, $unit, 1.125 - 2.0 ** -52, false],
        [7.0, 8.0, $unit, $unit, 1.0, true],
        [7.0, 8.0, $unit, $below, 1.0, false],
        [7.0, 8.0, $below, $unit, 1.0, false],
        [8.0, 8.0, 0.0, 0.0, 1.0, true],
        // 1/(1-2^-53) exceeds 1+2^-53, while the rounded quotient
        // alone need not expose the exact difference at the boundary.
        [1.0, 1.0 - 2.0 ** -53, 2.0 ** -53, 1.0, 2.0, false],
        [1.0, 1.0 + 2.0 ** -52, 2.0 ** -52, 1.0, 2.0, true],
    ];
    // Multiplying both operands by an exact power of two preserves
    // the quotient. Include signs, subnormals, and huge finite values.
    foreach ([-1074, -1022, -16, 0, 1000] as $power) {
        $scale = 2.0 ** $power;
        foreach ($rows as $i => [$value, $divisor, $absolute, $relative, $maximum, $expected]) {
            // The final two ratios use adjacent mantissas and must not
            // be rounded to a different ratio on the subnormal grid.
            if ($power < -970 && $i >= 7) {
                continue;
            }
            foreach ([-1.0, 1.0] as $sign) {
                foreach ([-1.0, 1.0] as $divisorSign) {
                    yield [
                        Binary64Arithmetic::isWithinQuotientTolerance(
                            $sign * $value * $scale,
                            $divisorSign * $divisor * $scale,
                            1.0,
                            $absolute,
                            $relative,
                            $maximum,
                        ),
                        $expected,
                        "quotient tolerance/$power/$i/$sign/$divisorSign",
                    ];
                }
            }
        }
    }
}

/** @return \Generator<int, array{mixed, mixed, string}> */
function negativePowerDomainCases(): \Generator
{
    foreach ([-PHP_FLOAT_MAX, -2.0, -1.0, -0.5, -5e-324] as $base) {
        foreach ([-1.5, -0.75, -0.5, 0.25, 0.5, 1.5, 5e-324] as $exponent) {
            foreach ([
                fn () => FloatMath::power($base, $exponent),
                fn () => (new Number($base))->power($exponent)->value,
            ] as $i => $operation) {
                try {
                    $operation();
                    $rejected = false;
                } catch (NumberDomainException) {
                    $rejected = true;
                }
                yield [$rejected, true, "negative fractional power/$base/$exponent/$i"];
            }
        }
    }
}

/** @return \Generator<int, array{mixed, mixed, string}> */
function distanceKernelCases(): \Generator
{
    // Exact Euclidean lengths of Pythagorean vectors. Equal coordinate
    // pairs may occur anywhere, and the zero distance is positive zero.
    foreach ([-1074, -1022, 0, 1000] as $power) {
        $scale = 2.0 ** $power;
        $cases = [
            [[[0.0, 3.0 * $scale], [1.0, 1.0], [0.0, -4.0 * $scale]], 5.0 * $scale],
            [[[PHP_FLOAT_MAX, PHP_FLOAT_MAX], [-0.0, 0.0]], 0.0],
            [[[1.0, 1.0], [0.0, $scale], [0.0, 2.0 * $scale], [0.0, -2.0 * $scale]], 3.0 * $scale],
        ];
        foreach ($cases as $i => [$coordinates, $expected]) {
            foreach ([null, 0.0, $expected, 1.0, INF] as $j => $estimate) {
                yield [
                    precisionFloatBits(Binary64Arithmetic::distance($coordinates, $estimate)),
                    precisionFloatBits($expected),
                    "exact distance/$power/$i/$j",
                ];
            }
        }
    }
}

/** @return \Generator<int, array{mixed, mixed, string}> */
function precisionInvariantCases(): \Generator
{
    yield from precisionComparisonCases();
    yield from precisionDecimalMidpointCases();
    yield from precisionRootEstimateCases();
    yield from precisionRootMidpointCases();
    yield from integerRepresentabilityCases();
    yield from quotientToleranceKernelCases();
    yield from negativePowerDomainCases();
    yield from distanceKernelCases();
    foreach (precisionPowerVectors() as [$base, $exponent, $expected]) {
        yield from precisionPowerCases($base, $exponent, $expected);
    }
}
