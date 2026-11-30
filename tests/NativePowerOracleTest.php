<?php

declare(strict_types=1);

use function Componenta\Number\Tests\Support\nativePowerOracleCases;

require_once __DIR__.'/Support/NativePowerOracle.php';

it('matches exact native integer power contracts and binary64 rounding independently', function (string $group): void {
    foreach (nativePowerOracleCases($group) as [$actual, $expected, $label]) {
        expect($actual)->toBe($expected, $label);
    }
})->with(['ordinary', 'range', 'huge', 'fractional']);
