<?php

declare(strict_types=1);

use Componenta\Number\DecimalThreshold;
use Componenta\Number\Exception\InvalidNumberException;

it('orders candidates against the same decimal threshold on repeated calls', function (
    int|float|string $reference,
    mixed $below,
    mixed $equal,
    mixed $above,
): void {
    $threshold = new DecimalThreshold($reference);

    expect($threshold->compare($below))->toBe(-1)
        ->and($threshold->compare($equal))->toBe(0)
        ->and($threshold->compare($above))->toBe(1)
        ->and($threshold->compare($equal))->toBe(0);
})->with([
    'integers' => [3, 2, 3, 4],
    'integer and decimal text' => [3, '2.9999999999999999999', '3.0', '3.0000000000000000001'],
    'finite floats' => [1.234, 1.233, '1.2340', 1.235],
    'integer precision' => ['9007199254740993', 9007199254740992.0, '9007199254740993.0', '9007199254740994'],
    'arbitrary exponent' => ['1e100000000000000000000', '9e99999999999999999999', '10e99999999999999999999', '2e100000000000000000000'],
]);

it('returns null for candidates outside the finite decimal domain', function (mixed $value): void {
    $threshold = new DecimalThreshold(1.0);

    expect($threshold->compare($value))->toBeNull();
})->with([null, true, 'Infinity', 'invalid', NAN, INF, -INF, [[]]]);

it('rejects invalid configured decimal thresholds', function (int|float|string $reference): void {
    expect(static fn () => new DecimalThreshold($reference))->toThrow(InvalidNumberException::class);
})->with(['invalid', NAN, INF, -INF]);

it('preserves a finite float threshold when a serialized value is restored', function (): void {
    $threshold = new DecimalThreshold(1.234);
    $prior = ini_set('serialize_precision', '3');

    try {
        $restored = unserialize(serialize($threshold), ['allowed_classes' => [DecimalThreshold::class]]);

        expect($restored->compare(1.233))->toBe(-1)
            ->and($restored->compare('1.234'))->toBe(0)
            ->and($restored->compare(1.235))->toBe(1);
    } finally {
        if ($prior !== false) {
            ini_set('serialize_precision', $prior);
        }
    }
});

it('rejects serialized thresholds with missing configuration', function (): void {
    $class = DecimalThreshold::class;
    $payload = sprintf('O:%d:"%s":0:{}', strlen($class), $class);

    expect(static fn () => unserialize($payload, ['allowed_classes' => [$class]]))
        ->toThrow(InvalidNumberException::class, 'Invalid serialized decimal threshold.');
});
