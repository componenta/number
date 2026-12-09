<?php

declare(strict_types=1);

use Componenta\Number\NumericAggregate as A;
use Componenta\Number\Exception\InvalidNumberException;
use Componenta\Number\Exception\NumberDomainException;
use Componenta\Number\Exception\NumberOverflowException;
use Componenta\Number\Exception\NumberResourceLimitException;

/** Include the native result type in exact binary64 assertions. */
function aggregateFloatBits(int|float $value): string
{
    return is_float($value) ? bin2hex(pack('E', $value)) : 'int:' . $value;
}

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
        ->and(aggregateFloatBits(A::sum([0.0])))->toBe('0000000000000000')
        ->and(aggregateFloatBits(A::sum([-1.0, 1.0])))->toBe('0000000000000000')
        ->and(aggregateFloatBits(A::sum([0, -0.0])))->toBe('0000000000000000')
        ->and(A::average([PHP_FLOAT_MAX, PHP_FLOAT_MAX]))->toBe(PHP_FLOAT_MAX)
        ->and(A::average([PHP_INT_MAX, PHP_INT_MAX]))->toBe((float) PHP_INT_MAX)
        ->and(A::average([1e16, 1.0, -1e16]))->toBe(1.0 / 3.0)
        ->and(A::average([1, 2]))->toBe(1.5)
        ->and(aggregateFloatBits(A::average([$tiny, 0.0])))->toBe('0000000000000000')
        ->and(aggregateFloatBits(A::average([-$tiny, 0.0])))->toBe('8000000000000000')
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
        ->and(aggregateFloatBits(A::product([1e200, 1e200, 0.0])))->toBe('0000000000000000')
        ->and(A::product([2, 0.5]))->toBe(1.0)
        ->and(A::product([1.0 + 2.0 ** -52, 1.0 - 2.0 ** -52]))->toBe(1.0)
        ->and(aggregateFloatBits(A::product([-0.0, 2])))->toBe('8000000000000000')
        ->and(aggregateFloatBits(A::product([-0.0, -2])))->toBe('0000000000000000')
        ->and(aggregateFloatBits(A::product([-$tiny, 0.5])))->toBe('8000000000000000')
        ->and(aggregateFloatBits(A::product([$tiny, 0.25])))->toBe('0000000000000000')
        ->and(aggregateFloatBits(A::product([-$tiny, 0.25])))->toBe('8000000000000000')
        ->and(fn () => A::product([PHP_FLOAT_MAX, 2.0]))->toThrow(NumberOverflowException::class)
        ->and(fn () => A::product(array_fill(0, 70, 2.0 ** 1000)))->toThrow(NumberOverflowException::class);

    $underflow = array_fill(0, 70, 2.0 ** -1000);
    expect(aggregateFloatBits(A::product($underflow)))->toBe('0000000000000000')
        ->and(aggregateFloatBits(A::product([-1, ...$underflow])))->toBe('8000000000000000');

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
        ->and(aggregateFloatBits(A::product([...$mixed, -0.0], $budget)))->toBe('8000000000000000')
        ->and(fn () => A::product([...$mixed, NAN], $budget))->toThrow(InvalidNumberException::class)
        ->and(fn () => A::product([0, 'bad']))->toThrow(InvalidNumberException::class);
});

it('compares native values exactly and preserves the first tied representation', function (): void {
    expect(A::min([2, 1.0, 1]))->toBe(1.0)
        ->and(A::max([1, 2, 2.0]))->toBe(2)
        ->and(A::min([5]))->toBe(5)
        ->and(A::max([-5]))->toBe(-5)
        ->and(aggregateFloatBits(A::min([-0.0, 0.0])))->toBe('8000000000000000')
        ->and(fn () => A::min([]))->toThrow(NumberDomainException::class)
        ->and(fn () => A::max([]))->toThrow(NumberDomainException::class);
    if (PHP_INT_SIZE === 8) {
        expect(A::max([9007199254740992.0, 9007199254740993]))->toBe(9007199254740993)
            ->and(A::min([9007199254740993, 9007199254740992.0]))->toBe(9007199254740992.0);
    }
});

it('requires finite native numbers regardless of keys or caller coercion', function (): void {
    foreach (['1', true, null, [], new stdClass(), new \Componenta\Number\Number(1), INF, -INF, NAN] as $bad) {
        foreach (['sum', 'product', 'average', 'min', 'max'] as $method) {
            expect(fn () => A::$method([1, $bad]))->toThrow(function (InvalidNumberException $error) use ($bad): void {
                expect($error->getMessage())->toContain('finite int or float', 'got ' . get_debug_type($bad));
            });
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
    expect(aggregateFloatBits(A::average([1.0, 2.0 ** -53, 0.0])))
        ->toBe('3fd5555555555556');
});

it('rounds a multi-factor product only once', function (): void {
    $next = 1.0 + 2.0 ** -52;
    expect(aggregateFloatBits(A::product([$next, $next, 1.25])))
        ->toBe('3ff4000000000003');
});

it('returns positive zero for an exact zero mean', function (): void {
    expect(aggregateFloatBits(A::average([-0.0, -0.0])))
        ->toBe('0000000000000000')
        ->and(aggregateFloatBits(A::average([-1.0, 1.0])))
        ->toBe('0000000000000000');
});

it('preserves the first tied zero in either extremum', function (string $method): void {
    expect(aggregateFloatBits(A::$method([0.0, -0.0])))->toBe('0000000000000000')
        ->and(aggregateFloatBits(A::$method([-0.0, 0.0])))->toBe('8000000000000000')
        ->and(A::$method([0, -0.0]))->toBe(0)
        ->and(aggregateFloatBits(A::$method([-0.0, 0])))->toBe('8000000000000000');
})->with(['min', 'max']);

it('accepts an odd coefficient exactly at the budget and rejects the next larger product', function (): void {
    $budget = PHP_INT_SIZE * 8;
    $factor = (1 << ($budget - 2)) + 1;
    $expected = PHP_INT_SIZE === 8 ? '43d8000000000000' : '41d8000000600000';

    expect(aggregateFloatBits(A::product([$factor, 3, 0.5], $budget)))->toBe($expected)
        ->and(fn () => A::product([$factor, 3, 3, 0.5], $budget))->toThrow(NumberResourceLimitException::class)
        ->and(aggregateFloatBits(A::product([$factor, 3, 3, -0.0], $budget)))->toBe('8000000000000000')
        ->and(fn () => A::product([$factor, 3, 3, 0.0, NAN], $budget))->toThrow(InvalidNumberException::class);
});

it('honors the default coefficient limit for products whose scaled values stay finite', function (): void {
    $factors = array_fill(0, 1260, 1.0 + 2.0 ** -52);
    // Both final odd factors keep the result near one after scaling. Their
    // exact coefficients occupy 65,536 and 65,537 bits respectively.
    expect(aggregateFloatBits(A::product([...$factors, 32769, 2.0 ** -15])))->toBe('3ff00020000004ec')
        ->and(fn () => A::product([...$factors, 65537, 2.0 ** -16]))->toThrow(NumberResourceLimitException::class);
});

it('retains the exact product across multiple native coefficient batches', function (int $count, string $expected): void {
    $values = (static function () use ($count): Generator {
        for ($i = 0; $i < $count; ++$i) {
            yield 3;
        }
        yield 2.0 ** -$count;
    })();

    expect(aggregateFloatBits(A::product($values)))->toBe($expected);
})->with([
    '20 factors' => [20, '40a9fa8372200000'],
    '39 factors' => [39, '415c1ec8b85c2ffc'],
    '40 factors' => [40, '416517168a4523fd'],
    '100 factors' => [100, '43969194f299cdda'],
    '1000 factors' => [1000, '647f2dd011353699'],
]);

it('preserves both native batches and wide binary64 factors in either order', function (): void {
    $factor = 1.0 + 2.0 ** -52;
    $values = [3, 5, $factor, 7, 0.5];
    expect(aggregateFloatBits(A::product($values)))->toBe('404a400000000002')
        ->and(aggregateFloatBits(A::product(array_reverse($values))))->toBe('404a400000000002');
});

it('continues sign tracking and validation after exceeding the coefficient budget', function (): void {
    $budget = PHP_INT_SIZE * 8;
    $factors = array_fill(0, $budget, 3);

    expect(aggregateFloatBits(A::product([...$factors, -0.0, -3], $budget)))
        ->toBe('0000000000000000')
        ->and(fn () => A::product([...$factors, 0, INF], $budget))
        ->toThrow(InvalidNumberException::class);
});

it('propagates the identical source exception after exceeding the product budget', function (): void {
    $error = new RuntimeException('source after budget');
    $budget = PHP_INT_SIZE * 8;
    $source = (static function () use ($budget, $error): Generator {
        yield from array_fill(0, 3 * $budget, 3);
        throw $error;
    })();

    try {
        A::product($source, $budget);
        throw new LogicException('Expected the original source exception.');
    } catch (RuntimeException $caught) {
        expect($caught)->toBe($error);
    }
});

it('rounds sums on both sides of the binary64 overflow midpoint', function (): void {
    expect(A::sum([PHP_FLOAT_MAX, 2.0 ** 969]))->toBe(PHP_FLOAT_MAX)
        ->and(A::sum([-PHP_FLOAT_MAX, -(2.0 ** 969)]))->toBe(-PHP_FLOAT_MAX)
        ->and(fn () => A::sum([PHP_FLOAT_MAX, 2.0 ** 970]))->toThrow(NumberOverflowException::class)
        ->and(fn () => A::sum([-PHP_FLOAT_MAX, -(2.0 ** 970)]))->toThrow(NumberOverflowException::class);
});

it('rounds a product at both subnormal midpoint parities', function (): void {
    $tiny = 2.0 ** -1074;

    expect(aggregateFloatBits(A::product([$tiny, 0.5])))->toBe('0000000000000000')
        ->and(aggregateFloatBits(A::product([-3.0 * $tiny, 0.5])))->toBe('8000000000000002')
        ->and(aggregateFloatBits(A::product([PHP_FLOAT_MIN, 1.0 - 2.0 ** -53])))->toBe('0010000000000000');
});

it('rounds products just above the zero midpoint to the smallest subnormal', function (): void {
    $threeSubnormals = 3.0 * 2.0 ** -1074;

    expect(aggregateFloatBits(A::product([$threeSubnormals, 0.25])))->toBe('0000000000000001')
        ->and(aggregateFloatBits(A::product([-$threeSubnormals, 0.25])))->toBe('8000000000000001');
});

it('preserves the exact budget when a native batch meets a wide binary64 factor', function (): void {
    $factor = 1.0 + 2.0 ** -52;

    expect(aggregateFloatBits(A::product([2049, $factor], 64)))->toBe('40a0020000000001')
        ->and(fn () => A::product([4097, $factor], 64))->toThrow(NumberResourceLimitException::class);
});

it('keeps the product sign when nonzero factors underflow far below the subnormal range', function (): void {
    expect(aggregateFloatBits(A::product([PHP_FLOAT_MIN, PHP_FLOAT_MIN])))->toBe('0000000000000000')
        ->and(aggregateFloatBits(A::product([-PHP_FLOAT_MIN, PHP_FLOAT_MIN])))->toBe('8000000000000000');
});


it('preserves the first tied extremum while rejecting later invalid input', function (string $method): void {
    $source = (static function (): Generator {
        yield 'same' => 2.0;
        yield 'same' => 2;
        yield 'same' => 2.0;
        yield 'same' => NAN;
    })();
    expect(fn () => A::$method($source))->toThrow(InvalidNumberException::class);

    $valid = (static function (): Generator {
        yield 'same' => 2.0;
        yield 'same' => 2;
        yield 'same' => 2.0;
    })();
    expect(A::$method($valid))->toBe(2.0);
})->with(['min', 'max']);
