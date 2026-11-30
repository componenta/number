<?php

declare(strict_types=1);

require __DIR__.'/bootstrap.php';

use Componenta\Number\Divisor;

foreach (json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR) as [$label, $divisor, $value, $expected]) {
    $samples = [];
    for ($i = 0; $i < 3; ++$i) {
        $start = hrtime(true);
        $actual = (new Divisor($divisor, maxInputLength: null))->matches($value);
        $samples[] = (hrtime(true) - $start) / 1e6;
        if ($actual !== $expected) {
            throw new RuntimeException("Incorrect result: $label");
        }
    }
    sort($samples, SORT_NUMERIC);
    printf("%s (%d divisor bytes): %.3f ms median, 3 fresh instances\n", $label, strlen($divisor), $samples[1]);
}
