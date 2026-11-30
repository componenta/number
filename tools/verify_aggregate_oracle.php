<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use Componenta\Number\Exception\NumberExceptionInterface;
use Componenta\Number\NumericAggregate as A;

$rows = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
foreach ($rows as $index => [$method, $encoded, $budget, $expected]) {
    $values = (static function () use ($encoded): Generator {
        foreach ($encoded as [$type, $value]) {
            // Repeated keys also ensure the iterable is not materialized.
            yield 'same' => match ($type) {
                'i' => (int) $value,
                'f' => unpack('E', hex2bin($value))[1],
                default => throw new LogicException('Unknown oracle operand type.'),
            };
        }
    })();
    try {
        $result = match ($method) {
            'sum' => A::sum($values),
            'product' => A::product($values, $budget),
            'average' => A::average($values),
            'min' => A::min($values),
            'max' => A::max($values),
            default => throw new LogicException('Unknown aggregate oracle operation.'),
        };
        $actual = is_int($result) ? ['i', (string) $result] : ['f', bin2hex(pack('E', $result))];
    } catch (NumberExceptionInterface $error) {
        $actual = ['e', (new ReflectionClass($error))->getShortName()];
    }
    if ($actual !== $expected) {
        throw new RuntimeException(json_encode([$index, $method, $encoded, $budget, $actual, $expected], JSON_THROW_ON_ERROR));
    }
}
printf("PHP %s (%d-bit): %d independent aggregate checks passed.\n", PHP_VERSION, PHP_INT_SIZE * 8, count($rows));
