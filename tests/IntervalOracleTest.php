<?php

declare(strict_types=1);

use function Componenta\Number\Tests\Support\rangeOracleCases;
use function Componenta\Number\Tests\Support\sequenceOracleCases;

require_once __DIR__.'/Support/IntervalOracle.php';

it('matches independently rounded indexed binary64 progression terms and termination', function (string $group): void {
    foreach (sequenceOracleCases('float', $group) as [$actual, $expected, $label]) {
        expect($actual)->toBe($expected, $label);
    }
})->with(['finite', 'exception', 'prefix']);

it('matches arbitrary precision native integer progression terms and termination', function (string $group): void {
    foreach (sequenceOracleCases('int', $group) as [$actual, $expected, $label]) {
        expect($actual)->toBe($expected, $label);
    }
})->with(['finite', 'exception', 'prefix']);

it('preserves exact decimal interval membership and selected scalar representation', function (int $group): void {
    foreach (rangeOracleCases($group) as [$actual, $expected, $label]) {
        expect($actual)->toBe($expected, $label);
    }
})->with([0, 1, 2, 3, 4]);
