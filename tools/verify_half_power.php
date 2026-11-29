<?php

declare(strict_types=1);

require __DIR__.'/bootstrap.php';

use Componenta\Number\Exception\NumberOverflowException;
use Componenta\Number\FloatMath;

$rows = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
foreach ($rows as [$baseBits, $exponent, $expected]) {
    $base = unpack('Ebase', hex2bin($baseBits))['base'];
    try {
        $actual = bin2hex(pack('E', FloatMath::power($base, $exponent)));
    } catch (NumberOverflowException) {
        $actual = '7ff0000000000000';
    }
    if ($actual !== $expected) {
        throw new RuntimeException(json_encode([$baseBits, $exponent, $expected, $actual], JSON_THROW_ON_ERROR));
    }
}
printf("PHP %s (%d-bit): %d independent half-integer power checks passed.\n", PHP_VERSION, PHP_INT_SIZE * 8, count($rows));
