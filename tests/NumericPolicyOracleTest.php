<?php

declare(strict_types=1);

use function Componenta\Number\Tests\Support\numericPolicyCases;

require_once __DIR__.'/Support/NumericPolicyOracle.php';

it('enforces exact numerical policy boundaries independently of class constant declarations', function (string $precision): void {
    $previous = ini_get('serialize_precision');
    try {
        ini_set('serialize_precision', $precision);
        foreach (numericPolicyCases() as [$actual, $expected, $label]) {
            expect($actual)->toBe($expected, $label);
        }
    } finally {
        ini_set('serialize_precision', (string) $previous);
    }
})->with(['-1', '3']);
