<?php
declare(strict_types=1);

use Componenta\Number\NumericRange as R;
use Componenta\Number\NumericSequence as S;
use Componenta\Number\Exception\InvalidNumberException;
use Componenta\Number\Exception\NumberDomainException;
use Componenta\Number\Exception\NumberResourceLimitException;

it('preserves exact open and closed range semantics', function (): void {
    $r = new R('9007199254740992','9007199254740994',false,true);
    expect($r->contains('9007199254740992'))->toBeFalse()
        ->and($r->contains('9007199254740993'))->toBeTrue()
        ->and($r->contains('9007199254740994'))->toBeTrue()
        ->and($r->contains('9007199254740995'))->toBeFalse()
        ->and($r->contains(NAN))->toBeFalse()
        ->and((new R(-1,1))->clamp(2))->toBe(1)
        ->and((new R(-1,1))->clamp('0.5'))->toBe('0.5')
        ->and((new R('1e999','2e999'))->contains('1.5e999'))->toBeTrue()
        ->and(fn () => $r->clamp(1))->toThrow(InvalidNumberException::class)
        ->and(fn () => new R(2,1))->toThrow(InvalidNumberException::class)
        ->and(fn () => new R(1,1,false))->toThrow(InvalidNumberException::class)
        ->and(unserialize(serialize($r))->contains('9007199254740993'))->toBeTrue();
});

it('iterates independently and includes only reachable endpoints', function (): void {
    $s = S::integers(1,6,2);
    $a = $s->getIterator();
    $b = $s->getIterator();
    $a->next();
    expect($a->current())->toBe(3)
        ->and($b->current())->toBe(1)
        ->and(iterator_to_array($s))->toBe([1,3,5])
        ->and(iterator_to_array($s))->toBe([1,3,5])
        ->and(iterator_to_array(S::integers(5,1,-2)))->toBe([5,3,1])
        ->and(iterator_to_array(S::integers(PHP_INT_MAX-1,PHP_INT_MAX,2)))->toBe([PHP_INT_MAX-1])
        ->and(iterator_to_array(S::integers(PHP_INT_MIN+1,PHP_INT_MIN,-2)))->toBe([PHP_INT_MIN+1])
        ->and(iterator_to_array(S::floats(0,1,0.25)))->toBe([0.0,0.25,0.5,0.75,1.0])
        ->and(iterator_to_array(S::floats(PHP_FLOAT_MAX,PHP_FLOAT_MAX,1.0)))->toBe([PHP_FLOAT_MAX])
        ->and(iterator_to_array(unserialize(serialize($s))))->toBe([1,3,5]);
});

it('rejects invalid steps and terminates safely on float stagnation', function (): void {
    expect(fn () => S::floats(0,1,0.0))->toThrow(InvalidNumberException::class)
        ->and(fn () => S::floats(0,1,-1.0))->toThrow(InvalidNumberException::class)
        ->and(fn () => S::floats(0,INF,1))->toThrow(InvalidNumberException::class)
        ->and(fn () => S::integers(2,1,1))->toThrow(InvalidNumberException::class);
    $s = S::floats(1e20, 2e20, 1.0)->getIterator();
    expect($s->current())->toBe(1e20)
        ->and(fn () => $s->next())->toThrow(NumberDomainException::class);
});

it('constructs enormous sequences lazily without materializing them', function (): void {
    $s = S::integers(PHP_INT_MIN,PHP_INT_MAX);
    $iterator = $s->getIterator();
    expect($iterator->current())->toBe(PHP_INT_MIN);
    $iterator->next();
    expect($iterator->current())->toBe(PHP_INT_MIN+1);
});

it('admits a native integer sequence whose exact length equals a small limit', function (): void {
    $step = intdiv(PHP_INT_MAX, 4) + 1;
    expect(iterator_to_array(S::boundedAscending(0, PHP_INT_MAX, $step, 4), false))
        ->toBe([0, $step, 2 * $step, 3 * $step]);
});

it('counts signed endpoint sequences without overflowing the native width', function (): void {
    $values = S::boundedAscending(PHP_INT_MIN, PHP_INT_MAX - 1, PHP_INT_MAX, 3);
    expect(iterator_to_array($values, false))->toBe([PHP_INT_MIN, -1, PHP_INT_MAX - 1]);
    $step = intdiv(PHP_INT_MAX, 2) + 2;
    $overLimit = S::boundedAscending(PHP_INT_MIN + 2, PHP_INT_MAX - 1, $step, 3);
    expect(fn () => $overLimit->current())
        ->toThrow(NumberResourceLimitException::class, 'Range exceeds the maximum number of elements.');
});

it('preflights the inclusive integer boundary without collecting the sequence', function (): void {
    $limit = 1_000_000;
    $step = 1 << 40;
    $end = $step * $limit - 1;
    expect(S::boundedAscending(0, $end, $step, $limit)->current())->toBe(0)
        ->and(fn () => S::boundedAscending(0, $end + 1, $step, $limit)->current())
        ->toThrow(NumberResourceLimitException::class, 'Range exceeds the maximum number of elements.');
})->skip(PHP_INT_SIZE !== 8, 'Requires native 64-bit integers.');

it('preflights bounded floating sequences using the actual rounded endpoint', function (): void {
    expect(iterator_to_array(S::boundedAscending(0.0, 1.0, 0.1, 11)))->toBe([
        0.0, 0.1, 0.2, 0.30000000000000004, 0.4, 0.5,
        0.6000000000000001, 0.7000000000000001, 0.8, 0.9, 1.0,
    ])->and(fn () => S::boundedAscending(0.0, 1.0, 0.1, 10)->current())
        ->toThrow(NumberResourceLimitException::class)
        ->and(iterator_to_array(S::boundedAscending(0.0, 0.3, 0.1, 3)))->toBe([0.0, 0.1, 0.2])
        ->and(fn () => S::boundedAscending(0, 1, 0, 3)->current())->toThrow(InvalidNumberException::class)
        ->and(fn () => S::boundedAscending(2, 1, 1, 3)->current())->toThrow(InvalidNumberException::class)
        ->and(fn () => S::boundedAscending(0, 1, 1, 0)->current())->toThrow(InvalidNumberException::class);
});

it('keeps mixed integral steps exact across the native upper bound', function (): void {
    if (PHP_INT_SIZE !== 8) {
        test()->markTestSkipped('Requires native 64-bit integers.');
    }
    expect(iterator_to_array(S::boundedAscending(PHP_INT_MAX - 1, -(float) PHP_INT_MIN, 1, 3)))
        ->toBe([PHP_INT_MAX - 1, PHP_INT_MAX, -(float) PHP_INT_MIN])
        ->and(iterator_to_array(S::boundedAscending(9007199254740993, 9007199254740995, 1.0, 3)))
        ->toBe([9007199254740993, 9007199254740994, 9007199254740995]);
});

it('never yields a rounded value behind the original mixed native start', function (): void {
    if (PHP_INT_SIZE !== 8) {
        test()->markTestSkipped('Requires native 64-bit integers.');
    }
    // The exact next term is 18014398509481985.25. Its nearest binary64
    // value is 18014398509481984.0, behind the original integer start.
    $values = S::boundedAscending(18014398509481985, 18014398509481990, 0.25, 100);
    expect($values->current())->toBe(18014398509481985)
        ->and(fn () => $values->next())->toThrow(NumberDomainException::class);
});
