<?php

declare(strict_types=1);

namespace Componenta\Number\Tests\Support;

use Componenta\Number\Exception\NumberExceptionInterface;
use Componenta\Number\IntegerMath as M;
use Componenta\Number\NativeResultMode;
use RoundingMode;

/**
 * Independent integer rounding and promotion boundary witnesses.
 * The two native limits end in 7 and -8, and the positive half-tie
 * immediately below the maximum has an even truncated coefficient.
 * Binary64 encodings are exact integer-to-float reference conversions.
 *
 * @return \Generator<int, array{array{string, string}, array{string, string}, string}>
 */
function integerPromotionCases(string $group): \Generator
{
    $native64 = PHP_INT_SIZE === 8;
    $overflow = ['e', 'NumberOverflowException'];
    $modes = [null, NativeResultMode::Checked, NativeResultMode::PreferInteger];

    $observe = static function (callable $call): array {
        try {
            $result = $call();
            return is_int($result) ? ['i', (string) $result] : ['f', bin2hex(pack('E', $result))];
        } catch (NumberExceptionInterface $error) {
            return ['e', (new \ReflectionClass($error))->getShortName()];
        }
    };

    if ($group === 'native-limit') {
        $nearest = [RoundingMode::HalfAwayFromZero, RoundingMode::HalfTowardsZero,
            RoundingMode::HalfEven, RoundingMode::HalfOdd];
        $tiesUp = [RoundingMode::HalfAwayFromZero, RoundingMode::HalfOdd];
        $positive = ['i', (string) (PHP_INT_MAX - 7)];
        $negative = ['i', (string) (PHP_INT_MIN + 8)];
        $positiveFloat = ['f', $native64 ? '43e0000000000000' : '41e0000000400000'];
        $negativeFloat = ['f', $native64 ? 'c3e0000000000000' : 'c1e0000000400000'];
        foreach ([
            [PHP_INT_MAX, [...$nearest, RoundingMode::AwayFromZero, RoundingMode::PositiveInfinity], $positive, $positiveFloat],
            [PHP_INT_MIN, [...$nearest, RoundingMode::AwayFromZero, RoundingMode::NegativeInfinity], $negative, $negativeFloat],
            [PHP_INT_MAX - 2, [...$tiesUp, RoundingMode::AwayFromZero, RoundingMode::PositiveInfinity], $positive, $positiveFloat],
            [-(PHP_INT_MAX - 2), [...$tiesUp, RoundingMode::AwayFromZero, RoundingMode::NegativeInfinity], $negative, $negativeFloat],
        ] as [$value, $outsideModes, $inside, $promoted]) {
            foreach (RoundingMode::cases() as $rounding) {
                foreach ($modes as $mode) {
                    $expected = in_array($rounding, $outsideModes, true)
                        ? ($mode === NativeResultMode::PreferInteger ? $promoted : $overflow)
                        : $inside;
                    $label = "$group/$value/{$rounding->name}/" . ($mode?->name ?? 'default');
                    yield [$observe(fn () => M::round($value, -1, $rounding, $mode)), $expected, $label];
                }
            }
        }
        return;
    }

    if ($group === 'coarse') {
        // For each precision, a nonzero magnitude of 42 is below the
        // halfway point. Only directed rounding away from zero produces
        // a nonzero decimal power. 10^308 is finite; 10^309 is not.
        $powers = [
            [-strlen((string) PHP_INT_MAX), $native64 ? '43e158e460913d00' : '4202a05f20000000',
                $native64 ? 'c3e158e460913d00' : 'c202a05f20000000'],
            [-307, '7fac7b1f3cac7433', 'ffac7b1f3cac7433'],
            [-308, '7fe1ccf385ebc8a0', 'ffe1ccf385ebc8a0'],
            [-309, null, null],
            [PHP_INT_MIN, null, null],
        ];
        foreach ($powers as [$precision, $positiveBits, $negativeBits]) {
            foreach ([42, -42] as $value) {
                $directed = $value > 0 ? RoundingMode::PositiveInfinity : RoundingMode::NegativeInfinity;
                $bits = $value > 0 ? $positiveBits : $negativeBits;
                foreach (RoundingMode::cases() as $rounding) {
                    foreach ($modes as $mode) {
                        $nonzero = $rounding === RoundingMode::AwayFromZero || $rounding === $directed;
                        $expected = !$nonzero ? ['i', '0']
                            : ($mode === NativeResultMode::PreferInteger && $bits !== null ? ['f', $bits] : $overflow);
                        $label = "$group/$value/$precision/{$rounding->name}/" . ($mode?->name ?? 'default');
                        yield [$observe(fn () => M::round($value, $precision, $rounding, $mode)), $expected, $label];
                    }
                }
            }
        }
        return;
    }

    if ($group === 'division') {
        // Truncation does not become ordinary floating division in the
        // preferred mode. Only the exact overflowing native quotient promotes.
        foreach ($modes as $mode) {
            foreach ([
                [PHP_INT_MIN, -1, $mode === NativeResultMode::PreferInteger
                    ? ['f', $native64 ? '43e0000000000000' : '41e0000000000000'] : $overflow],
                [PHP_INT_MIN, 1, ['i', (string) PHP_INT_MIN]],
                [-7, 3, ['i', '-2']],
                [7, -3, ['i', '-2']],
                [1, 0, ['e', 'NumberDivisionByZeroException']],
            ] as [$left, $right, $expected]) {
                $label = "$group/$left/$right/" . ($mode?->name ?? 'default');
                yield [$observe(fn () => M::divide($left, $right, $mode)), $expected, $label];
            }
        }
        return;
    }

    throw new \LogicException('Unknown integer promotion witness group.');
}
