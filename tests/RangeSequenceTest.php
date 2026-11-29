<?php
declare(strict_types=1);

use Componenta\Number\NumericRange as R;
use Componenta\Number\NumericSequence as S;
use Componenta\Number\Exception\InvalidNumberException;
use Componenta\Number\Exception\NumberDomainException;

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
