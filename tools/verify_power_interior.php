<?php

declare(strict_types=1);

require __DIR__.'/bootstrap.php';

use Componenta\Number\FloatMath;

$rows = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
$decode = static fn (string $bits): float => unpack('Evalue', hex2bin($bits))['value'];
$different = 0;
foreach ($rows as [$base, $exponent, $expected, $lower, $upper]) {
    $actual = FloatMath::power($decode($base), $decode($exponent));
    if ($actual < $decode($lower) || $actual > $decode($upper)) {
        throw new RuntimeException(json_encode([$base,$exponent,$expected,bin2hex(pack('E',$actual))], JSON_THROW_ON_ERROR));
    }
    if (bin2hex(pack('E', $actual)) !== $expected) {
        ++$different;
    }
}
printf("PHP %s (%d-bit): %d ordinary power checks within two ULPs; %d not correctly rounded.\n",
    PHP_VERSION, PHP_INT_SIZE * 8, count($rows), $different);
