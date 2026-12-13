<?php

declare(strict_types=1);

use Componenta\Number\NumericSequence as S;
use Componenta\Number\Exception\NumberDomainException;

use function Componenta\Number\Tests\Support\floatResultBits;

use function Componenta\Number\Tests\Support\sequenceGridCases;

require_once __DIR__.'/Support/ContractExpectations.php';
require_once __DIR__.'/Support/SequenceGridOracle.php';

it('rounds each float progression term from the original represented operands without accumulating output error', function (float $start, float $end, float $step, array $expected): void {
    // Expected bit patterns from independent Python Fraction:
    // float(Fraction(start) + i * Fraction(step)), not repeated float add.
    $sequence = S::floats($start, $end, $step);
    $bits = floatResultBits(...);
    expect(array_map($bits, iterator_to_array($sequence)))->toBe($expected)
        ->and(array_map($bits, iterator_to_array($sequence)))->toBe($expected);
})->with([
    [0.0, 1.0, 0.1, [
        '0000000000000000','3fb999999999999a','3fc999999999999a','3fd3333333333334',
        '3fd999999999999a','3fe0000000000000','3fe3333333333334','3fe6666666666667',
        '3fe999999999999a','3feccccccccccccd','3ff0000000000000',
    ]],
    [1.0, 0.0, -0.1, [
        '3ff0000000000000','3feccccccccccccd','3fe999999999999a','3fe6666666666666',
        '3fe3333333333333','3fe0000000000000','3fd9999999999999','3fd3333333333332',
        '3fc9999999999998','3fb9999999999996',
    ]],
    [-1.0, 0.0, 0.1, [
        'bff0000000000000','bfeccccccccccccd','bfe999999999999a','bfe6666666666666',
        'bfe3333333333333','bfe0000000000000','bfd9999999999999','bfd3333333333332',
        'bfc9999999999998','bfb9999999999996',
    ]],
    [-0.3, 0.3, 0.1, [
        'bfd3333333333333','bfc9999999999999','bfb9999999999998','3c80000000000000',
        '3fb999999999999c','3fc999999999999b',
    ]],
]);

it('does not insert a decimal endpoint when the represented progression crosses it', function (): void {
    expect(iterator_to_array(S::floats(0.0, 0.3, 0.1)))->toBe([0.0, 0.1, 0.2])
        ->and(iterator_to_array(S::floats(0.0, 0.31, 0.1)))->toBe([0.0, 0.1, 0.2, 0.30000000000000004]);
});

it('preserves finite terms even when an indexed multiplication alone would overflow', function (): void {
    $max = PHP_FLOAT_MAX;
    expect(iterator_to_array(S::floats(-$max, $max, $max)))->toBe([-$max, 0.0, $max])
        ->and(iterator_to_array(S::floats($max, -$max, -$max)))->toBe([$max, 0.0, -$max])
        ->and(iterator_to_array(S::floats(0.0, 3*5e-324, 5e-324)))->toBe([0.0, 5e-324, 2*5e-324, 3*5e-324])
        ->and(bin2hex(pack('E', iterator_to_array(S::floats(-0.0, 0.0, 1.0))[0])))->toBe('8000000000000000');
});

it('remains lazy and raises the domain exception at the first nonadvancing rounded term', function (): void {
    $sequence = S::floats(1.0, 2.0, 2.0 ** -54);
    $iterator = $sequence->getIterator();
    expect($iterator->current())->toBe(1.0)
        ->and(fn () => $iterator->next())->toThrow(NumberDomainException::class);
    $ascending = S::floats(0.0, PHP_FLOAT_MAX, 0.1)->getIterator();
    expect($ascending->current())->toBe(0.0)
        ->and(pack('E', $ascending->current()))->toBe(pack('E', 0.0));
    $ascending->next();
    expect($ascending->current())->toBe(0.1);
});

it('preserves exact binary grids across zero and the last representable grid point', function (): void {
    $bits = floatResultBits(...);
    expect(array_map($bits, iterator_to_array(S::floats(-0.25, 0.25, 0.125))))->toBe([
        'bfd0000000000000', 'bfc0000000000000', '0000000000000000',
        '3fc0000000000000', '3fd0000000000000',
    ])->and(array_map($bits, iterator_to_array(S::floats(0.25, -0.25, -0.125))))->toBe([
        '3fd0000000000000', '3fc0000000000000', '0000000000000000',
        'bfc0000000000000', 'bfd0000000000000',
    ])->and(array_map($bits, iterator_to_array(S::floats(9007199254740990.0, 9007199254740992.0, 1.0))))->toBe([
        '433ffffffffffffe', '433fffffffffffff', '4340000000000000',
    ]);

    $unsafe = S::floats(9007199254740990.0, 9007199254740996.0, 1.0)->getIterator();
    expect($unsafe->current())->toBe(9007199254740990.0);
    $unsafe->next();
    expect($unsafe->current())->toBe(9007199254740991.0);
    $unsafe->next();
    expect($unsafe->current())->toBe(9007199254740992.0)
        ->and(fn () => $unsafe->next())->toThrow(NumberDomainException::class);
});

it('preserves exact progression terms and termination across binary64 grids and mixed representations', function (): void {
    foreach (sequenceGridCases() as [$actual, $expected, $label]) {
        expect($actual)->toBe($expected, $label);
    }
});
