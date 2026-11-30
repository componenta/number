<?php

declare(strict_types=1);

use function Componenta\Number\Tests\Support\longDecimalBoundaryCases;

require_once __DIR__.'/Support/LongDecimalBoundaryOracle.php';

it('preserves exact decimal midpoint decisions across lexical length and significant-digit boundaries', function (string $group): void {
    foreach (longDecimalBoundaryCases($group) as [$actual, $expected, $label]) {
        expect($actual)->toBe($expected, $label);
    }
})->with(['length', 'significant', 'compensated', 'grammar']);
