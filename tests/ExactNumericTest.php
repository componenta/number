<?php
declare(strict_types=1);

use Componenta\Number\NumericComparator as N;
use Componenta\Number\Divisor;
use Componenta\Number\Percentage;
use Componenta\Number\Exception\InvalidNumberException;

it('matches independent exact decimal vectors from Filter', function (): void {
    $vectors = json_decode(file_get_contents(__DIR__.'/Fixtures/exact-numeric-vectors.json'), true, flags: JSON_THROW_ON_ERROR);
    foreach ($vectors['compare'] as [$a, $b, $expected]) {
        expect(N::compareDecimal($a, $b))->toBe($expected);
        expect(N::compareDecimal($b, $a))->toBe(-$expected);
    }
    foreach ($vectors['multiple'] as [$value, $divisor, $expected]) {
        $prepared = new Divisor($divisor);
        expect($prepared->matches($value))->toBe($expected);
        expect($prepared->matches($value))->toBe($expected);
    }
    foreach ($vectors['parity'] as [$value, $even, $odd]) {
        expect(N::isEven($value))->toBe($even);
        expect(N::isOdd($value))->toBe($odd);
        expect(N::isIntegral($value))->toBe($even || $odd);
    }
});

it('rejects unsupported values without coercion', function (mixed $value): void {
    expect(N::isNumeric($value))->toBeFalse()
        ->and(N::tryCompareDecimal($value, 0))->toBeNull()
        ->and(N::isIntegral($value))->toBeFalse()
        ->and((new Divisor(1))->matches($value))->toBeFalse();
})->with([[null], [true], [false], [[]], [NAN], [INF], [-INF], [''], ['0x10'], ['42abc'], ["42\0"], ['1e'], ['.']]);

it('distinguishes exact and approximate divisibility', function (): void {
    $d = new Divisor('0.1');
    expect($d->matches(0.1 + 0.2))->toBeFalse()
        ->and($d->matchesApproximately(0.1 + 0.2))->toBeTrue()
        ->and($d->matchesApproximately('0.30000000000000004'))->toBeFalse()
        ->and($d->matchesApproximately(NAN))->toBeFalse()
        ->and(fn () => new Divisor('0e100'))->toThrow(InvalidNumberException::class);
});

it('does not mutate serialization precision', function (): void {
    $old = ini_get('serialize_precision');
    try {
        foreach (['3', '17', '-1'] as $precision) {
            ini_set('serialize_precision', $precision);
            expect(N::compareDecimal(1.234, '1.234'))->toBe(0)
                ->and(N::compareDecimal(1.234, '1.233'))->toBe(1)
                ->and(ini_get('serialize_precision'))->toBe($precision);
        }
    } finally {
        ini_set('serialize_precision', (string) $old);
    }
});

it('floors percentages without rounding across an integer boundary', function (int $count, float $percentage, int $expected): void {
    expect(Percentage::floorOf($count, $percentage))->toBe($expected);
})->with([[1000, 2.9, 29], [1000, 2.8999999999999995, 28], [1000, 99.99999999999999, 999], [PHP_INT_MAX, 100.0, PHP_INT_MAX], [PHP_INT_MAX, 0.0, 0], [100, PHP_FLOAT_MIN, 0]]);

it('rejects invalid percentage arguments', function (): void {
    expect(fn () => Percentage::floorOf(-1, 20))->toThrow(InvalidNumberException::class)
        ->and(fn () => Percentage::floorOf(10, NAN))->toThrow(InvalidNumberException::class)
        ->and(fn () => Percentage::floorOf(10, 101))->toThrow(InvalidNumberException::class);
});

it('restores prepared divisors without trusting cached arithmetic', function (): void {
    $d = new Divisor('0.125');
    expect($d->matches('0.375'))->toBeTrue();
    $copy = unserialize(serialize($d));
    expect($copy->divisor)->toBe('0.125')
        ->and($copy->matches('0.375'))->toBeTrue()
        ->and($copy->matches('0.376'))->toBeFalse();
});

it('calculates approximate percentages without avoidable intermediate overflow', function (): void {
    expect(Percentage::of(PHP_FLOAT_MAX,100.0))->toBe(PHP_FLOAT_MAX)
        ->and(Percentage::of(-200,25))->toBe(-50.0)
        ->and(Percentage::ratio(PHP_FLOAT_MAX,PHP_FLOAT_MAX))->toBe(100.0)
        ->and(Percentage::ratio(1,4))->toBe(25.0)
        ->and(fn () => Percentage::ratio(1,0))->toThrow(\Componenta\Number\Exception\NumberDivisionByZeroException::class);
});

it('allows native rounded reconstruction only under the explicit quotient policy', function (): void {
    // The represented quotient differs from 504415491 by about 3.758e-8,
    // beyond the strict 1e-9 cap. Native multiplication rounds back to the
    // same represented candidate. Both public policies are intentional.
    $divisor = new Divisor(1.7833960000000006e238);
    $value = 8.995725689874364e246;

    expect($divisor->matches($value))->toBeFalse()
        ->and($divisor->matchesApproximately($value))->toBeFalse()
        ->and($divisor->matchesApproximately($value, true))->toBeTrue();
});
