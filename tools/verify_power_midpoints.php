<?php

declare(strict_types=1);

require __DIR__.'/bootstrap.php';

use Componenta\Number\Exception\NumberOverflowException;
use Componenta\Number\FloatMath;
use Componenta\Number\Internal\Binary64Arithmetic;
use Componenta\Number\Number;

set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
    throw new ErrorException($message, 0, $severity, $file, $line);
});

if (isset($argv[1], $argv[2])) {
    if (!class_exists(Binary64Arithmetic::class, false)
        || (new ReflectionClass(Binary64Arithmetic::class))->getFileName() !== realpath($argv[1])
        || hash_file('sha256', $argv[1]) !== $argv[2]) {
        throw new LogicException('Power midpoint oracle loaded the wrong source.');
    }
}

$decode = static function (string $bits): float {
    if (strlen($bits) !== 16 || strspn($bits, '0123456789abcdef') !== 16) {
        throw new LogicException('Invalid binary64 oracle operand.');
    }
    $value = unpack('Evalue', hex2bin($bits))['value'];
    if (!is_finite($value)) {
        throw new LogicException('Non-finite oracle operand.');
    }
    return $value;
};

$rows = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
$count = 0;
foreach ($rows as [$baseBits, $exponentBits, $expected]) {
    $base = $decode($baseBits);
    $exponent = $decode($exponentBits);
    foreach ([
        'FloatMath' => static fn () => FloatMath::power($base, $exponent),
        'Number' => static fn () => (new Number($base))->power($exponent)->value,
    ] as $api => $operation) {
        try {
            $value = $operation();
            if (!is_float($value) || !is_finite($value)) {
                throw new LogicException('Expected a finite binary64 result.');
            }
            $actual = bin2hex(pack('E', $value));
        } catch (NumberOverflowException) {
            $actual = '7ff0000000000000';
        }
        if ($actual !== $expected) {
            throw new RuntimeException(json_encode([$api, $baseBits, $exponentBits, $expected, $actual],
                JSON_THROW_ON_ERROR));
        }
        ++$count;
    }
}
printf("PHP %s (%d-bit): %d exact power midpoint checks passed.\n", PHP_VERSION, PHP_INT_SIZE * 8, $count);
