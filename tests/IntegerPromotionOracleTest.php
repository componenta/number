<?php

declare(strict_types=1);

use function Componenta\Number\Tests\Support\integerPromotionCases;

require_once __DIR__.'/Support/IntegerPromotionOracle.php';

it('rounds and divides original native integers according to the explicit result mode', function (string $group): void {
    foreach (integerPromotionCases($group) as [$actual, $expected, $label]) {
        expect($actual)->toBe($expected, $label);
    }
})->with(['native-limit', 'coarse', 'division']);
