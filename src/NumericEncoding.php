<?php

declare(strict_types=1);

namespace Componenta\Number;

use Componenta\Number\Exception\InvalidNumberException;

/** Lossless scalar encoding for PHP object serialization. */
final class NumericEncoding
{
    private function __construct() {}

    /** @return int|string|array{float: string} */
    public static function encode(int|float|string $value): int|string|array
    {
        return is_float($value)
            ? ['float' => bin2hex(pack('E', $value))]
            : $value;
    }

    /**
     * Only tagged binary64 values preserve all bits at any serialize_precision.
     * The owning constructor must still validate its numerical domain.
     *
     * @throws InvalidNumberException
     */
    public static function decode(mixed $value): int|float|string
    {
        if (is_int($value) || is_string($value)) {
            return $value;
        }

        if (!is_array($value) || array_keys($value) !== ['float']
            || !is_string($value['float']) || strlen($value['float']) !== 16
            || strspn($value['float'], '0123456789abcdefABCDEF') !== 16) {
            throw new InvalidNumberException('Invalid serialized numeric scalar.');
        }

        $bytes = hex2bin($value['float']);
        if ($bytes === false) {
            throw new InvalidNumberException('Invalid serialized numeric scalar.');
        }
        $decoded = unpack('Evalue', $bytes);
        if ($decoded === false || !is_float($decoded['value'] ?? null)) {
            throw new InvalidNumberException('Invalid serialized floating-point scalar.');
        }

        return $decoded['value'];
    }
}
