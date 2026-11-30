<?php

declare(strict_types=1);

use function Componenta\Number\Tests\Support\percentageZeroCases;

require_once __DIR__.'/Support/PercentageZeroOracle.php';

it('preserves both IEEE zero signs in percentages and rejects either zero divisor', function (): void {
    foreach (percentageZeroCases() as [$actual, $expected, $label]) {
        expect($actual)->toBe($expected, $label);
    }
});
