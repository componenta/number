<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use Componenta\Number\Exception\NumberExceptionInterface;
use Componenta\Number\NumericAggregate as A;
use Componenta\Number\NativeResultMode;

// Valid oracle cases must not produce PHP diagnostics, even if a result
// happens to match the mathematical reference.
set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
    throw new ErrorException($message, 0, $severity, $file, $line);
});

// Fault-injection runs must load the exact mutated source, not fall back
// to the original class through the autoloader.
if (isset($argv[1], $argv[2])) {
    if (!class_exists(A::class, false)
        || (new ReflectionClass(A::class))->getFileName() !== realpath($argv[1])
        || hash_file('sha256', $argv[1]) !== $argv[2]) {
        throw new LogicException('Aggregate oracle loaded the wrong source.');
    }
}

$rows = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
foreach ($rows as $index => [$method, $encoded, $budget, $expected]) {
    $values = (static function () use ($encoded): Generator {
        foreach ($encoded as [$type, $value]) {
            // Reject narrowing or malformed oracle operands before calling
            // the library; repeated keys detect key-based deduplication.
            if ($type === 'i' && is_string($value) && (string) (int) $value === $value) {
                yield 'same' => (int) $value;
            } elseif ($type === 'f' && is_string($value) && strlen($value) === 16
                && strspn($value, '0123456789abcdef') === 16) {
                yield 'same' => unpack('E', hex2bin($value))[1];
            } else {
                throw new LogicException('Invalid or nonrepresentable oracle operand.');
            }
        }
    })();
    try {
        $result = match ($method) {
            'sum' => A::sum($values),
            'sum-prefer-integer' => A::sum($values, NativeResultMode::PreferInteger),
            'product' => $budget === null ? A::product($values) : A::product($values, $budget),
            'average' => A::average($values),
            'average-prefer-integer' => A::average($values, NativeResultMode::PreferInteger),
            'min' => A::min($values),
            'max' => A::max($values),
            default => throw new LogicException('Unknown aggregate oracle operation.'),
        };
        $actual = is_int($result) ? ['i', (string) $result] : ['f', bin2hex(pack('E', $result))];
    } catch (NumberExceptionInterface $error) {
        $actual = ['e', (new ReflectionClass($error))->getShortName()];
    } catch (ErrorException $error) {
        // Report PHP diagnostics independently of mathematical mismatches.
        // A non-mutated run must still fail on every such diagnostic.
        fwrite(STDERR, 'NUMBER_AGGREGATE_DIAGNOSTIC ' . json_encode(
            [$index, $method, $error->getSeverity(), $error->getFile(), $error->getLine(), $error->getMessage()],
            JSON_THROW_ON_ERROR,
        ) . PHP_EOL);
        exit(2);
    }
    if ($actual !== $expected) {
        fwrite(STDERR, 'NUMBER_AGGREGATE_MISMATCH ' . json_encode(
            [$index, $method, $actual, $expected], JSON_THROW_ON_ERROR,
        ) . PHP_EOL);
        exit(1);
    }
}
printf("PHP %s (%d-bit): %d independent aggregate checks passed.\n", PHP_VERSION, PHP_INT_SIZE * 8, count($rows));
