<?php

declare(strict_types=1);

use function Componenta\Number\Tests\Support\arithmeticCompletionCases;

require_once __DIR__.'/Support/ArithmeticCompletion.php';

it('rejects invalid radices before shortcuts and completes small exact conversions', function (): void {
    foreach (arithmeticCompletionCases('radix') as [$actual, $expected, $label]) {
        expect($actual)->toBe($expected, $label);
    }
});

it('completes bounded integer recurrences and preserves exact results or documented exceptions', function (): void {
    foreach (arithmeticCompletionCases('integer') as [$actual, $expected, $label]) {
        expect($actual)->toBe($expected, $label);
    }
});

it('completes small unsigned decimal operations without PHP diagnostics or loss of exactness', function (): void {
    foreach (arithmeticCompletionCases('decimal') as [$actual, $expected, $label]) {
        expect($actual)->toBe($expected, $label);
    }
});

it('completes bounded binary, dyadic and power arithmetic without diagnostics or nontermination', function (string $group): void {
    foreach (arithmeticCompletionCases($group) as [$actual, $expected, $label]) {
        expect($actual)->toBe($expected, $label);
    }
})->with(['binary', 'dyadic', 'power']);
