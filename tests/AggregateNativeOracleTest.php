<?php

declare(strict_types=1);

use function Componenta\Number\Tests\Support\aggregateNativeCases;

require_once __DIR__.'/Support/AggregateNativeOracle.php';

it('satisfies exact aggregate contracts across native coefficient widths', function (): void {
    foreach (aggregateNativeCases() as [$actual, $expected, $label]) {
        expect($actual)->toBe($expected, $label);
    }
});
