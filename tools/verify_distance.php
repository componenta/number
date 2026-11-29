<?php

declare(strict_types=1);

require __DIR__.'/bootstrap.php';

use Componenta\Number\FloatMath;
use Componenta\Number\Exception\NumberOverflowException;

$rows = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
$count = 0;
foreach ($rows as [$pairs, $expected]) {
    $from = array_column($pairs,0);
    $to = array_column($pairs,1);
    try {
        $result = count($pairs) === 2
            ? FloatMath::distance2D(...[...$from,...$to])
            : FloatMath::distance3D(...[...$from,...$to]);
        $actual = bin2hex(pack('E',$result));
    } catch (NumberOverflowException) {
        $actual = null;
    }
    if ($actual !== $expected) {
        throw new RuntimeException(json_encode([$pairs,$expected,$actual], JSON_THROW_ON_ERROR));
    }
    ++$count;
}
printf("PHP %s: %d independent distance-boundary checks passed.\n", PHP_VERSION, $count);
