<?php

declare(strict_types=1);

require __DIR__.'/bootstrap.php';

use Componenta\Number\FloatMath;

$rows = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
$count = 0;
foreach ($rows as [$a, $b, $absolute, $relative, $expected]) {
    $actual = FloatMath::isApproximatelyEqual((float)$a, (float)$b, (float)$absolute, (float)$relative);
    if ($actual !== $expected) {
        throw new RuntimeException(json_encode([$a,$b,$absolute,$relative,$expected,$actual], JSON_THROW_ON_ERROR));
    }
    ++$count;
}
printf("PHP %s: %d independent exact tolerance-boundary checks passed.\n", PHP_VERSION, $count);
