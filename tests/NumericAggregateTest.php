<?php

declare(strict_types=1);

use Componenta\Number\NumericAggregate as A;
use Componenta\Number\Exception\InvalidNumberException;
use Componenta\Number\Exception\NumberDomainException;
use Componenta\Number\Exception\NumberOverflowException;
use Componenta\Number\Exception\NumberResourceLimitException;

it('preserves integer identities and rejects only final integer overflow', function (): void {
    expect(A::sum([]))->toBe(0)
        ->and(A::product([]))->toBe(1)
        ->and(A::sum([1, 2, 3]))->toBe(6)
        ->and(A::sum([PHP_INT_MAX, 1, -1]))->toBe(PHP_INT_MAX)
        ->and(A::sum([PHP_INT_MIN, -1, 1]))->toBe(PHP_INT_MIN)
        ->and(A::sum([PHP_INT_MIN, PHP_INT_MAX]))->toBe(-1)
        ->and(A::product([PHP_INT_MIN, -1, -1]))->toBe(PHP_INT_MIN)
        ->and(A::product([PHP_INT_MAX, 2, 0]))->toBe(0)
        ->and(A::product([3, -2, 7]))->toBe(-42)
        ->and(fn () => A::sum([PHP_INT_MAX, 1]))->toThrow(NumberOverflowException::class)
        ->and(fn () => A::sum([PHP_INT_MIN, -1]))->toThrow(NumberOverflowException::class)
        ->and(fn () => A::product([PHP_INT_MAX, 2]))->toThrow(NumberOverflowException::class)
        ->and(fn () => A::product([PHP_INT_MIN, -1]))->toThrow(NumberOverflowException::class);
});

it('rounds exact represented floating sums and means only at the end', function (): void {
    $tiny = 2.0 ** -1074;
    expect(A::sum([1e16, 1.0, -1e16]))->toBe(1.0)
        ->and(A::sum([PHP_FLOAT_MAX, PHP_FLOAT_MAX, -PHP_FLOAT_MAX]))->toBe(PHP_FLOAT_MAX)
        ->and(A::sum([PHP_FLOAT_MAX, $tiny, -PHP_FLOAT_MAX]))->toBe($tiny)
        ->and(A::sum([1.0, 2.0 ** -53]))->toBe(1.0)
        ->and(A::sum([1.0, 2.0 ** -53, $tiny]))->toBe(1.0 + 2.0 ** -52)
        ->and(A::sum([1, 0.0]))->toBe(1.0)
        ->and(bin2hex(pack('E', A::sum([0.0]))))->toBe('0000000000000000')
        ->and(bin2hex(pack('E', A::sum([-1.0, 1.0]))))->toBe('0000000000000000')
        ->and(bin2hex(pack('E', A::sum([0, -0.0]))))->toBe('0000000000000000')
        ->and(A::average([PHP_FLOAT_MAX, PHP_FLOAT_MAX]))->toBe(PHP_FLOAT_MAX)
        ->and(A::average([PHP_INT_MAX, PHP_INT_MAX]))->toBe((float) PHP_INT_MAX)
        ->and(A::average([1e16, 1.0, -1e16]))->toBe(1.0 / 3.0)
        ->and(A::average([1, 2]))->toBe(1.5)
        ->and(bin2hex(pack('E', A::average([$tiny, 0.0]))))->toBe('0000000000000000')
        ->and(bin2hex(pack('E', A::average([-$tiny, 0.0]))))->toBe('8000000000000000')
        ->and(fn () => A::sum([PHP_FLOAT_MAX, PHP_FLOAT_MAX]))->toThrow(NumberOverflowException::class)
        ->and(fn () => A::average([]))->toThrow(NumberDomainException::class);

    if (PHP_INT_SIZE === 8) {
        expect(A::sum([9007199254740993, -9007199254740992.0]))->toBe(1.0)
            ->and(A::average([9007199254740993, -9007199254740992.0]))->toBe(0.5);
    }
});

it('uses an exact product with split exponents and preserves signed underflow', function (): void {
    $tiny = 2.0 ** -1074;
    expect(A::product([PHP_FLOAT_MAX, 2.0, 0.5]))->toBe(PHP_FLOAT_MAX)
        ->and(A::product([$tiny, 0.5, 2.0]))->toBe($tiny)
        ->and(bin2hex(pack('E', A::product([1e200, 1e200, 0.0]))))->toBe('0000000000000000')
        ->and(A::product([2, 0.5]))->toBe(1.0)
        ->and(A::product([1.0 + 2.0 ** -52, 1.0 - 2.0 ** -52]))->toBe(1.0)
        ->and(bin2hex(pack('E', A::product([-0.0, 2]))))->toBe('8000000000000000')
        ->and(bin2hex(pack('E', A::product([-0.0, -2]))))->toBe('0000000000000000')
        ->and(bin2hex(pack('E', A::product([-$tiny, 0.5]))))->toBe('8000000000000000')
        ->and(fn () => A::product([PHP_FLOAT_MAX, 2.0]))->toThrow(NumberOverflowException::class)
        ->and(fn () => A::product(array_fill(0, 70, 2.0 ** 1000)))->toThrow(NumberOverflowException::class)
        ->and(bin2hex(pack('E', A::product(array_fill(0, 70, 2.0 ** -1000)))))->toBe('0000000000000000');

    $large = array_fill(0, 70, 2.0 ** 1000);
    $small = array_fill(0, 70, 2.0 ** -1000);
    expect(A::product([...$large, ...$small, -2]))->toBe(-2.0)
        ->and(A::product([...$small, ...$large, 2]))->toBe(2.0);
});

it('enforces explicit product coefficient limits without hiding subsequent invalid input', function (): void {
    $factors = array_fill(0, PHP_INT_SIZE * 8, 3);
    $mixed = [...$factors, 0.5];
    $budget = PHP_INT_SIZE * 8;
    expect(fn () => A::product([1], $budget - 1))->toThrow(NumberDomainException::class)
        ->and(fn () => A::product($factors, $budget))->toThrow(NumberOverflowException::class)
        ->and(fn () => A::product($mixed, $budget))->toThrow(NumberResourceLimitException::class)
        ->and(bin2hex(pack('E', A::product([...$mixed, -0.0], $budget))))->toBe('8000000000000000')
        ->and(fn () => A::product([...$mixed, NAN], $budget))->toThrow(InvalidNumberException::class)
        ->and(fn () => A::product([0, 'bad']))->toThrow(InvalidNumberException::class);
});

it('compares native values exactly and preserves the first tied representation', function (): void {
    expect(A::min([2, 1.0, 1]))->toBe(1.0)
        ->and(A::max([1, 2, 2.0]))->toBe(2)
        ->and(A::min([5]))->toBe(5)
        ->and(A::max([-5]))->toBe(-5)
        ->and(bin2hex(pack('E', A::min([-0.0, 0.0]))))->toBe('8000000000000000')
        ->and(fn () => A::min([]))->toThrow(NumberDomainException::class)
        ->and(fn () => A::max([]))->toThrow(NumberDomainException::class);
    if (PHP_INT_SIZE === 8) {
        expect(A::max([9007199254740992.0, 9007199254740993]))->toBe(9007199254740993)
            ->and(A::min([9007199254740993, 9007199254740992.0]))->toBe(9007199254740992.0);
    }
});

it('requires finite native numbers regardless of keys or caller coercion', function (): void {
    foreach (['1', true, null, [], new stdClass(), INF, -INF, NAN] as $bad) {
        foreach (['sum', 'product', 'average', 'min', 'max'] as $method) {
            expect(fn () => A::$method([1, $bad]))->toThrow(InvalidNumberException::class);
        }
    }

    foreach (['sum' => 6, 'product' => 6, 'average' => 2.0, 'min' => 1, 'max' => 3] as $method => $expected) {
        $source = (static function (): Generator {
            yield 'a' => 1;
            yield 'a' => 2;
            yield null => 3;
        })();
        expect(A::$method($source))->toBe($expected);
    }

    $error = new RuntimeException('source');
    foreach (['sum', 'product', 'average', 'min', 'max'] as $method) {
        $source = (static function () use ($error): Generator {
            yield 0;
            throw $error;
        })();
        expect(fn () => A::$method($source))->toThrow(RuntimeException::class, 'source');
    }
});

it('rounds average from the exact rational result instead of a rounded sum', function (): void {
    expect(bin2hex(pack('E', A::average([1.0, 2.0 ** -53, 0.0]))))
        ->toBe('3fd5555555555556');
});

it('rounds a multi-factor product only once', function (): void {
    $next = 1.0 + 2.0 ** -52;
    expect(bin2hex(pack('E', A::product([$next, $next, 1.25]))))
        ->toBe('3ff4000000000003');
});

it('returns positive zero for an exact zero mean', function (): void {
    expect(bin2hex(pack('E', A::average([-0.0, -0.0]))))
        ->toBe('0000000000000000')
        ->and(bin2hex(pack('E', A::average([-1.0, 1.0]))))
        ->toBe('0000000000000000');
});

it('preserves the first tied zero in either extremum', function (string $method): void {
    expect(bin2hex(pack('E', A::$method([0.0, -0.0]))))->toBe('0000000000000000')
        ->and(bin2hex(pack('E', A::$method([-0.0, 0.0]))))->toBe('8000000000000000')
        ->and(A::$method([0, -0.0]))->toBe(0)
        ->and(bin2hex(pack('E', A::$method([-0.0, 0]))))->toBe('8000000000000000');
})->with(['min', 'max']);

it('accepts an odd coefficient exactly at the budget and rejects the next larger product', function (): void {
    $budget = PHP_INT_SIZE * 8;
    $factor = (1 << ($budget - 2)) + 1;
    $expected = PHP_INT_SIZE === 8 ? '43d8000000000000' : '41d8000000600000';

    expect(bin2hex(pack('E', A::product([$factor, 3, 0.5], $budget))))->toBe($expected)
        ->and(fn () => A::product([$factor, 3, 3, 0.5], $budget))->toThrow(NumberResourceLimitException::class)
        ->and(bin2hex(pack('E', A::product([$factor, 3, 3, -0.0], $budget))))->toBe('8000000000000000')
        ->and(fn () => A::product([$factor, 3, 3, 0.0, NAN], $budget))->toThrow(InvalidNumberException::class);
});

it('retains the exact product across multiple native coefficient batches', function (int $count, string $expected): void {
    $values = (static function () use ($count): Generator {
        for ($i = 0; $i < $count; ++$i) {
            yield 3;
        }
        yield 2.0 ** -$count;
    })();

    expect(bin2hex(pack('E', A::product($values))))->toBe($expected);
})->with([
    '20 factors' => [20, '40a9fa8372200000'],
    '39 factors' => [39, '415c1ec8b85c2ffc'],
    '40 factors' => [40, '416517168a4523fd'],
    '100 factors' => [100, '43969194f299cdda'],
    '1000 factors' => [1000, '647f2dd011353699'],
]);
