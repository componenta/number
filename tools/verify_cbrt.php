<?php

declare(strict_types=1);

require __DIR__.'/bootstrap.php';

use Componenta\Number\FloatMath;

$rows = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
foreach ($rows as [$bits,$expected]) {
    $value = unpack('Evalue',hex2bin($bits))['value'];
    $actual = bin2hex(pack('E',FloatMath::cbrt($value)));
    if ($actual !== $expected) {
        throw new RuntimeException(json_encode([$bits,$expected,$actual],JSON_THROW_ON_ERROR));
    }
}
printf("PHP %s: %d independently rounded cube-root checks passed.\n",PHP_VERSION,count($rows));
