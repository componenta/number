<?php

declare(strict_types=1);

require __DIR__.'/bootstrap.php';

use Componenta\Number\Exception\NumberOverflowException;
use Componenta\Number\NumberParser;

$rows = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
foreach ($rows as $index => [$input, $expected]) {
    try {
        $actual = bin2hex(pack('E', NumberParser::parseFloat($input)));
    } catch (NumberOverflowException) {
        $actual = 'range';
    }
    if ($actual !== $expected) {
        throw new RuntimeException(json_encode([
            $index, strlen($input), substr($input, 0, 48), substr($input, -48),
            $expected, $actual,
        ], JSON_THROW_ON_ERROR));
    }
}
printf("PHP %s (%d-bit): %d independent long decimal rounding checks passed.\n", PHP_VERSION, PHP_INT_SIZE * 8, count($rows));
