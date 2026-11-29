<?php

declare(strict_types=1);

require __DIR__.'/bootstrap.php';

use Componenta\Number\FloatMath;

$rows = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
foreach ($rows as [$value,$lower,$upper]) {
    $actual = FloatMath::cbrt($value);
    if (!is_finite($actual) || $actual < $lower || $actual > $upper) {
        throw new RuntimeException(json_encode([$value,$lower,$upper,$actual],JSON_THROW_ON_ERROR));
    }
}
printf("PHP %s: %d independent cube-root checks within two ULPs passed.\n",PHP_VERSION,count($rows));
