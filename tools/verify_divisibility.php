<?php

declare(strict_types=1);

require __DIR__.'/bootstrap.php';

use Componenta\Number\Divisor;

$rows = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
foreach ($rows as [$divisor, $value]) {
    $divisor = (float)$divisor;
    $value = (float)$value;
    $check = new Divisor($divisor);
    echo json_encode([
        $check->matches($value),
        $check->matchesApproximately($value),
        json_encode($divisor, JSON_THROW_ON_ERROR),
        json_encode($value, JSON_THROW_ON_ERROR),
    ], JSON_THROW_ON_ERROR)."\n";
}
