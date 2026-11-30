<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../tests/Support/AggregateNativeOracle.php';

use Componenta\Number\NumericAggregate as A;
use function Componenta\Number\Tests\Support\aggregateNativeCases;

$checks = 0;
$check = static function (mixed $actual, mixed $expected) use (&$checks): void {
    if ($actual !== $expected || (is_float($expected) && pack('E', $actual) !== pack('E', $expected))) {
        throw new RuntimeException('Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
    ++$checks;
};

$check(A::sum([PHP_INT_MAX, 1, -1]), PHP_INT_MAX);
$check(A::sum([PHP_INT_MIN, -1, 1]), PHP_INT_MIN);
$check(A::sum([1e16, 1.0, -1e16]), 1.0);
$check(A::sum([PHP_FLOAT_MAX, 2.0 ** -1074, -PHP_FLOAT_MAX]), 2.0 ** -1074);
$check(A::average([PHP_FLOAT_MAX, PHP_FLOAT_MAX]), PHP_FLOAT_MAX);
$check(A::product([PHP_FLOAT_MAX, 2.0, 0.5]), PHP_FLOAT_MAX);
$check(A::product([2.0 ** -1074, 0.5, 2.0]), 2.0 ** -1074);
$check(A::product([PHP_INT_MIN, -1, -1]), PHP_INT_MIN);
$check(A::min([2, 1.0, 1]), 1.0);
$check(A::max([1, 2, 2.0]), 2);
$check(bin2hex(pack('E', A::product([-0.0, 2]))), '8000000000000000');

foreach (aggregateNativeCases() as [$actual, $expected, $label]) {
    if ($actual !== $expected) {
        throw new RuntimeException(json_encode([$label, $actual, $expected], JSON_THROW_ON_ERROR));
    }
    ++$checks;
}

mt_srand(91623);
for ($round = 0; $round < 2000; ++$round) {
    $values = [];
    for ($i = 0, $n = mt_rand(1, 8); $i < $n; ++$i) {
        $values[] = mt_rand(-10, 10);
    }

    $check(A::sum($values), array_sum($values));
    $check(A::product($values), array_product($values));
    $check(A::average($values), (float) (array_sum($values) / count($values)));
    $check(A::min($values), min($values));
    $check(A::max($values), max($values));
}

printf("NumericAggregate: %d checks passed.\n", $checks);
