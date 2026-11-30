<?php

declare(strict_types=1);

namespace Componenta\Number\Internal;

/** @internal */
final class FloatDecimalString
{
    private function __construct()
    {
    }

    public static function from(float $value): string
    {
        $serializePrecision = function_exists('ini_get') ? ini_get('serialize_precision') : false;

        if ($serializePrecision === '-1') {
            return json_encode(
                $value,
                JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR,
            );
        }

        return self::roundTrip($value);
    }

    /**
     * Used when the runtime is not already in JSON's shortest
     * decimal mode; never changes process or request configuration.
     * Search increasing significant-digit counts. The nearest decimal
     * suffices for symmetric binary64 rounding intervals. At a normal
     * power of two above PHP_FLOAT_MIN, the upper half-interval is twice
     * as wide as the lower one; also test the next higher decimal when
     * the nearest decimal lies below the value and fails to round back.
     */
    private static function roundTrip(float $value): string
    {
        if ($value == 0.0) {
            return fdiv(1.0, $value) < 0.0 ? '-0.0' : '0.0';
        }

        $sign = $value < 0.0 ? '-' : '';
        $value = abs($value);
        $asymmetric = $value > PHP_FLOAT_MIN
            && substr(bin2hex(pack('E', $value)), 3) === '0000000000000';

        // Seventeen significant decimal digits suffice for binary64.
        for ($precision = 1; $precision <= 17; $precision++) {
            // h is locale independent; g would depend on LC_NUMERIC.
            $nearest = sprintf('%.' . $precision . 'h', $value);
            $rounded = (float) $nearest;

            if ($rounded === $value) {
                return $sign . $nearest;
            }

            if (!$asymmetric || $rounded > $value) {
                continue;
            }

            // The nearest decimal lies below an asymmetric rounding cell.
            // Reconstruct its p-digit grid and test the next higher point.
            [$mantissa, $exponent] = explode('e', strtolower($nearest), 2) + [1 => '0'];
            $dot = strpos($mantissa, '.');
            $scale = (int) $exponent - ($dot === false ? 0 : strlen($mantissa) - $dot - 1);
            $digits = ltrim(str_replace('.', '', $mantissa), '0');
            $scale += strlen($digits) - $precision;
            $coefficient = str_pad(rtrim($digits, '0'), $precision, '0');
            $candidate = str_increment($coefficient) . 'e' . $scale;

            if ((float) $candidate === $value) {
                return $sign . $candidate;
            }
        }

        throw new \LogicException('Unable to format a finite float as a round-trip decimal');
    }
}
