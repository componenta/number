<?php

declare(strict_types=1);

require __DIR__.'/bootstrap.php';

use Componenta\Number\FloatMath;

$rows = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
$count = 0;
foreach ($rows as [$operation, $arguments, $expected]) {
    $args = array_map('floatval', $arguments);
    $result = match ($operation) {
        'map' => FloatMath::map(...$args),
        'lerp' => FloatMath::lerp(...$args),
        default => throw new RuntimeException('Unexpected affine oracle operation.'),
    };
    $actual = bin2hex(pack('E', $result));
    if ($actual !== $expected) {
        throw new RuntimeException(json_encode([$operation,$arguments,$actual,$expected], JSON_THROW_ON_ERROR));
    }
    ++$count;
}
printf("PHP %s: %d independent affine cancellation checks passed.\n", PHP_VERSION, $count);
