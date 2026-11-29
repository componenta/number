<?php

declare(strict_types=1);

require __DIR__.'/bootstrap.php';

use Componenta\Number\Exception\NumberOverflowException;
use Componenta\Number\FloatMath;

$rows = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
foreach ($rows as [$baseBits, $exponent, $kind, $expected]) {
    $base = unpack('Ebase', hex2bin($baseBits))['base'];
    $n = $kind === 'int' ? (int) $exponent : unpack('Eexponent', hex2bin($exponent))['exponent'];
    $overflow = $expected === '7ff0000000000000' || $expected === 'fff0000000000000';
    try {
        $actual = bin2hex(pack('E', FloatMath::power($base, $n)));
    } catch (NumberOverflowException $exception) {
        if ($overflow) {
            continue;
        }
        throw new RuntimeException(json_encode([$base, $exponent, $kind, $expected, 'overflow'], JSON_THROW_ON_ERROR), 0, $exception);
    }
    if ($overflow || $actual !== $expected) {
        throw new RuntimeException(json_encode([$base, $exponent, $kind, $expected, $actual], JSON_THROW_ON_ERROR));
    }
}
printf("PHP %s (%d-bit): %d independent integral power boundary checks passed.\n", PHP_VERSION, PHP_INT_SIZE * 8, count($rows));
