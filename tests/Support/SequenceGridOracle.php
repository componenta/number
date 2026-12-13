<?php

declare(strict_types=1);

namespace Componenta\Number\Tests\Support;

use Componenta\Number\Exception\NumberDomainException;
use Componenta\Number\NumericSequence;

require_once __DIR__.'/ArithmeticCompletion.php';
require_once __DIR__.'/ContractExpectations.php';

/**
 * Observe the public sequence, including the native representation and
 * the termination outcome. Unexpected runtime failures are not swallowed.
 * The small finite witnesses must never consume an unbounded iterator.
 *
 * @return array{string, list<string>}
 */
function sequenceGridObservation(callable $factory): array
{
    return guardedArithmeticCall(static function () use ($factory): array {
        $values = [];
        try {
            foreach ($factory() as $value) {
                $values[] = is_int($value) ? 'i:' . $value : 'f:' . floatResultBits($value);
                if (count($values) > 16) {
                    return ['too-many', $values];
                }
            }
        } catch (NumberDomainException) {
            return ['domain', $values];
        }
        return ['end', $values];
    });
}

/** @return \Generator<int, array{mixed, mixed, string}> */
function sequenceGridCases(): \Generator
{
    // Fraction(start) + i*Fraction(step), rounded once by Python's
    // independent rational-to-binary64 conversion. The sign-reflected
    // sequence has exactly the same magnitudes in descending order.
    foreach ([
        [
            'exponent-1023 transition',
            2.0 ** 1023 - 16 * (2.0 ** 970),
            2.0 ** 1023 + 12 * (2.0 ** 971),
            5 * (2.0 ** 970),
            [
                '7fdffffffffffff0', '7fdffffffffffff5', '7fdffffffffffffa',
                '7fdfffffffffffff', '7fe0000000000002', '7fe0000000000004',
                '7fe0000000000007', '7fe000000000000a', '7fe000000000000c',
            ],
        ],
        [
            'origin finer than step grid',
            9007199254740977.0,
            9007199254741024.0,
            6.0,
            [
                '433ffffffffffff1', '433ffffffffffff7', '433ffffffffffffd',
                '4340000000000002', '4340000000000004', '4340000000000008',
                '434000000000000a', '434000000000000e', '4340000000000010',
            ],
        ],
    ] as [$label, $start, $end, $step, $bits]) {
        foreach ([1, -1] as $sign) {
            $expected = array_map(static function (string $encoding) use ($sign): string {
                if ($sign < 0) {
                    $encoding = dechex(hexdec($encoding[0]) + 8) . substr($encoding, 1);
                }
                return 'f:' . $encoding;
            }, $bits);
            yield [
                sequenceGridObservation(fn () => NumericSequence::floats($sign * $start, $sign * $end, $sign * $step)),
                ['end', $expected],
                "$label/$sign",
            ];
        }
    }

    // Nonintegral mixed progressions retain the original start type and
    // round subsequent terms as floats, even if a term happens to be whole.
    yield [
        sequenceGridObservation(fn () => NumericSequence::boundedAscending(0, 1, 0.5, 3)),
        ['end', ['i:0', 'f:3fe0000000000000', 'f:3ff0000000000000']],
        'mixed integer origin and fractional step',
    ];
    yield [
        sequenceGridObservation(fn () => NumericSequence::boundedAscending(1.0, 3.5, 1, 3)),
        ['end', ['f:3ff0000000000000', 'f:4000000000000000', 'f:4008000000000000']],
        'mixed integer step and fractional endpoint',
    ];

    if (PHP_INT_SIZE === 8) {
        // The second rounded term is 2^53, strictly below the integer
        // endpoint 2^53+1. The next exact term rounds to 2^53 again,
        // so the documented nonadvancing-step exception must occur.
        // A lossy native int/float comparison falsely reaches the endpoint.
        yield [
            sequenceGridObservation(fn () => NumericSequence::boundedAscending(
                9007199254740990.0, 9007199254740993, 1.5, 3,
            )),
            ['domain', ['f:433ffffffffffffe', 'f:4340000000000000']],
            'mixed endpoint is not representable in binary64',
        ];
    }
}
