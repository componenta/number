<?php

declare(strict_types=1);

use function Componenta\Number\Tests\Support\floatRoundingCases;
use function Componenta\Number\Tests\Support\extremePrecisionCases;

require_once __DIR__.'/Support/FloatRoundingOracle.php';

it('rounds exact canonical decimals in all eight modes against an independent rational oracle', function (string $group, string $precision): void {
    $previous = ini_get('serialize_precision');
    try {
        ini_set('serialize_precision', $precision);
        foreach (floatRoundingCases($group) as [$actual, $expected, $label]) {
            expect($actual)->toBe($expected, $label);
        }
        expect(ini_get('serialize_precision'))->toBe($precision);
    } finally {
        ini_set('serialize_precision', (string) $previous);
    }
})->with(['ties', 'boundaries', 'random'])->with(['-1', '3']);

it('rounds at native minimum and maximum precisions without integer wraparound', function (): void {
    foreach (extremePrecisionCases() as [$actual, $expected, $label]) {
        expect($actual)->toBe($expected, $label);
    }
});
