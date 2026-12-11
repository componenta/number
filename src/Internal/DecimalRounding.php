<?php

declare(strict_types=1);

namespace Componenta\Number\Internal;

/** @internal */
final class DecimalRounding
{
    private function __construct() {}

    /** Exact signed coefficient for rounding a nonzero integer at negative precision. */
    public static function integerCoefficient(int $value, int $precision, \RoundingMode $mode): string
    {
        $negative = $value < 0;
        $digits = ltrim((string) $value, '-');
        $length = strlen($digits);
        $discard = $precision < -$length ? $length + 1 : -$precision;
        /** @var non-empty-string $digits */
        /** @var positive-int $discard */
        $quotient = self::coefficient($digits, $discard, $negative, $mode);
        return $negative && $quotient !== '0' ? '-' . $quotient : $quotient;
    }

    /**
     * Round a nonzero unsigned decimal coefficient after discarding positive
     * decimal places. The caller applies the sign and the target exponent.
     *
     * @param non-empty-string $digits
     * @param positive-int $discard
     * @return non-empty-string
     */
    public static function coefficient(
        string $digits,
        int $discard,
        bool $negative,
        \RoundingMode $mode,
    ): string {
        $length = strlen($digits);
        if ($discard > $length) {
            $quotient = '0';
            $half = -1;
        } else {
            $split = $length - $discard;
            $quotient = substr($digits, 0, $split);
            if ($quotient === '') {
                $quotient = '0';
            }
            $tail = substr($digits, $split);
            if (strspn($tail, '0') === $discard) {
                return $quotient;
            }
            $half = $tail[0] <=> '5';
            if ($half === 0 && strspn($tail, '0', 1) !== $discard - 1) {
                $half = 1;
            }
        }

        $odd = ((int) $quotient[strlen($quotient) - 1]) % 2 === 1;
        $increment = match ($mode) {
            \RoundingMode::TowardsZero => false,
            \RoundingMode::AwayFromZero => true,
            \RoundingMode::NegativeInfinity => $negative,
            \RoundingMode::PositiveInfinity => !$negative,
            \RoundingMode::HalfAwayFromZero => $half >= 0,
            \RoundingMode::HalfTowardsZero => $half > 0,
            \RoundingMode::HalfEven => $half > 0 || ($half === 0 && $odd),
            \RoundingMode::HalfOdd => $half > 0 || ($half === 0 && !$odd),
        };

        if (!$increment) {
            return $quotient;
        }
        return str_increment($quotient);
    }
}
