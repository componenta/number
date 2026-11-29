<?php

declare(strict_types=1);

require __DIR__.'/bootstrap.php';

use Componenta\Number\Exception\NumberOverflowException;
use Componenta\Number\FloatMath;

$rows = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
foreach ($rows as [$baseBits, $exponentBits, $expected]) {
    $base = unpack('Ebase', hex2bin($baseBits))['base'];
    $exponent = unpack('Eexponent', hex2bin($exponentBits))['exponent'];
    try {
        $actual = bin2hex(pack('E', FloatMath::power($base, $exponent)));
    } catch (NumberOverflowException) {
        $actual = '7ff0000000000000';
    }
    if ($actual !== $expected) {
        throw new RuntimeException(json_encode([$baseBits, $exponentBits, $expected, $actual], JSON_THROW_ON_ERROR));
    }
}
printf("PHP %s (%d-bit): %d independently certified fractional power boundary checks passed.\n", PHP_VERSION, PHP_INT_SIZE * 8, count($rows));
