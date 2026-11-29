<?php

declare(strict_types=1);

require __DIR__.'/bootstrap.php';

use Componenta\Number\FloatMath;
use Componenta\Number\Exception\NumberOverflowException;

// Expected results come from the separate Python Decimal oracle. Compare
// binary representations, not loose numeric equality (including signed zero).
$rows = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
$count = 0;
foreach ($rows as [$value, $precision, $mode, $expected]) {
    try {
        $actual = bin2hex(pack('E', FloatMath::round((float) $value, $precision, constant('RoundingMode::'.$mode))));
    } catch (NumberOverflowException) {
        $actual = null;
    }
    if ($actual !== $expected) {
        throw new RuntimeException(json_encode([$value, $precision, $mode, $actual, $expected], JSON_THROW_ON_ERROR));
    }
    ++$count;
}
printf("PHP %s: %d independent decimal float-rounding checks passed.\n", PHP_VERSION, $count);
