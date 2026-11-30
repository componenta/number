<?php

declare(strict_types=1);

namespace Componenta\Number\Tests\Support;

use Componenta\Number\Divisor;
use Componenta\Number\Exception\NumberResourceLimitException;
use Componenta\Number\NumericComparator;

/** @return bool|string The public outcome, distinguishing a resource rejection from false. */
function classifyDivisibilityPolicy(callable $operation): bool|string
{
    try {
        return $operation();
    } catch (NumberResourceLimitException) {
        return 'resource_limit';
    }
}

/** @return \Generator<int, array{mixed, mixed, string}> */
function numericPolicyCases(): \Generator
{
    // The limit counts bytes of the original lexeme, not significant
    // digits. The values below are mathematically three at either length.
    $allowed = str_repeat('0', 4095) . '3';
    $oversized = '0' . $allowed;
    $divisor = new Divisor(3);
    yield [classifyDivisibilityPolicy(fn () => $divisor->matches($allowed)), true, 'default operand boundary'];
    yield [classifyDivisibilityPolicy(fn () => $divisor->matches($oversized)), 'resource_limit', 'default operand exceeds limit'];
    yield [classifyDivisibilityPolicy(fn () => $divisor->matchesApproximately($oversized)), 'resource_limit', 'approximate operand exceeds limit'];
    yield [classifyDivisibilityPolicy(fn () => (new Divisor($allowed))->matches(3)), true, 'default divisor boundary'];
    yield [classifyDivisibilityPolicy(fn () => (new Divisor($oversized))->matches(3)), 'resource_limit', 'default divisor exceeds limit'];
    yield [classifyDivisibilityPolicy(fn () => NumericComparator::isMultipleOf($oversized, 3)), 'resource_limit', 'comparator default boundary'];
    yield [classifyDivisibilityPolicy(fn () => (new Divisor($oversized, null))->matches($oversized)), true, 'explicit trusted input'];

    // The exact represented distances from 1 are 8 and 9 ulps above,
    // and 16 and 17 half-ulps below. At this scale the absolute cap
    // is inactive and the relative tolerance is the deciding bound.
    $epsilon = 2.0 ** -52;
    $rows = [
        [1.0, 1.0 + 8.0 * $epsilon, false, true, 'relative upper inside'],
        [1.0, 1.0 + 9.0 * $epsilon, false, false, 'relative upper outside'],
        [1.0, 1.0 - 8.0 * $epsilon, false, true, 'relative lower inclusive'],
        [1.0, 1.0 - 8.5 * $epsilon, false, false, 'relative lower outside'],
        // At 2^20 the absolute cap decides: 4*2^-32 < 10^-9 < 5*2^-32.
        [1.0, 2.0 ** 20 + 4.0 * 2.0 ** -32, false, true, 'absolute upper inside'],
        [1.0, 2.0 ** 20 + 5.0 * 2.0 ** -32, false, false, 'absolute upper outside'],
        [1.0, 2.0 ** 20 - 8.0 * 2.0 ** -33, false, true, 'absolute lower inside'],
        [1.0, 2.0 ** 20 - 9.0 * 2.0 ** -33, false, false, 'absolute lower outside'],
        // Exact represented values are 7*2^53 and 7*2^54, respectively.
        // Their shortest round-trip decimal strings are 63050394783186940
        // and 126100789566373890, neither divisible by seven. The exact
        // quotient policy accepts the former and rejects the latter.
        [7.0, 63050394783186944.0, false, true, 'maximum exact quotient inclusive'],
        [7.0, 126100789566373888.0, false, false, 'maximum exact quotient exceeded'],
        // Strict decimal divisibility takes priority over approximate bounds.
        [1.0, 2.0 ** 54, true, true, 'strict match beyond quotient limit'],
    ];

    foreach ($rows as [$rate, $value, $strict, $approximate, $label]) {
        foreach ([-1.0, 1.0] as $divisorSign) {
            $constraint = new Divisor($divisorSign * $rate);
            foreach ([-1.0, 1.0] as $valueSign) {
                $input = $valueSign * $value;
                yield [$constraint->matches($input), $strict, "$label/$divisorSign/$valueSign strict"];
                yield [$constraint->matchesApproximately($input), $approximate, "$label/$divisorSign/$valueSign approximate"];
            }
        }
    }
}
