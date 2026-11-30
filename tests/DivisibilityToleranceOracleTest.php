<?php

declare(strict_types=1);

use function Componenta\Number\Tests\Support\divisibilityToleranceCases;

require_once __DIR__.'/Support/DivisibilityToleranceOracle.php';

it('decides exact decimal and approximate divisibility at independently computed rational policy boundaries', function (string $precision): void {
    foreach (divisibilityToleranceCases($precision) as [$actual, $expected, $label]) {
        expect($actual)->toBe($expected, $label);
    }
})->with(['-1', '3']);
