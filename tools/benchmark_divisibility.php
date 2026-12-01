<?php

declare(strict_types=1);

require __DIR__.'/bootstrap.php';

use Componenta\Number\Divisor;
use Componenta\Number\Exception\NumberResourceLimitException;

foreach (json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR) as $row) {
    [$label, $divisor, $value, $expected] = $row;
    $useDefault = ($row[4] ?? null) === 'default';
    $samples = [];
    for ($i = 0; $i < 3; ++$i) {
        $start = hrtime(true);
        try {
            $constraint = $useDefault ? new Divisor($divisor) : new Divisor($divisor, maxInputLength: null);
            $actual = $constraint->matches($value);
        } catch (NumberResourceLimitException) {
            $actual = 'resource_limit';
        }
        $samples[] = (hrtime(true) - $start) / 1e6;
        if ($actual !== $expected) {
            throw new RuntimeException("Incorrect result: $label");
        }
    }
    sort($samples, SORT_NUMERIC);
    printf("%s (%d divisor / %d candidate bytes): %.3f ms median, 3 fresh instances\n",
        $label, strlen($divisor), strlen($value), $samples[1]);
}
