<?php

declare(strict_types=1);

require __DIR__.'/bootstrap.php';

use Componenta\Number\Exception\NumberOverflowException;
use Componenta\Number\FloatMath;

$rows = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
$decode = static fn (string $bits): float => unpack('Evalue', hex2bin($bits))['value'];
foreach ($rows as [$base, $exponent, $expected]) {
    try {
        $actual = bin2hex(pack('E', FloatMath::power($decode($base), $decode($exponent))));
    } catch (NumberOverflowException) {
        // The extended oracle also includes positive powers rounding to infinity.
        $actual = '7ff0000000000000';
    }
    if ($actual !== $expected) {
        throw new RuntimeException(json_encode([$base,$exponent,$expected,$actual], JSON_THROW_ON_ERROR));
    }
}
printf("PHP %s (%d-bit): %d independently rounded ordinary and extreme power checks passed.\n",
    PHP_VERSION, PHP_INT_SIZE * 8, count($rows));
