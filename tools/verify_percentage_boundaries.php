<?php

declare(strict_types=1);

require __DIR__.'/bootstrap.php';

use Componenta\Number\Percentage;
use Componenta\Number\Exception\NumberOverflowException;

$rows = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
$count = 0;
foreach ($rows as [$operation, $a, $b, $expected]) {
    try {
        $result = match ($operation) {
            'of' => Percentage::of((float)$a, (float)$b),
            'ratio' => Percentage::ratio((float)$a, (float)$b),
            default => throw new RuntimeException('Unknown percentage operation.'),
        };
        $actual = bin2hex(pack('E', $result));
    } catch (NumberOverflowException) {
        $actual = null;
    }
    if ($actual !== $expected) {
        throw new RuntimeException(json_encode([$operation,$a,$b,$expected,$actual], JSON_THROW_ON_ERROR));
    }
    ++$count;
}
printf("PHP %s: %d independent percentage-boundary checks passed.\n", PHP_VERSION, $count);
