<?php

declare(strict_types=1);

namespace Componenta\Number\Tests\Support;

/**
 * Test-only comparison of finite, bounded decimal spellings. This uses PCRE
 * and native small exponent arithmetic, not Number's parser or comparator.
 * Preserve the decimal value without requiring one particular exponent style.
 *
 * @return array{bool, string, int}
 */
function decimalLexeme(string $text): array
{
    if (preg_match('/\A([+-]?)([0-9]*)(?:\.([0-9]*))?(?:[eE]([+-]?[0-9]+))?\z/', $text, $parts, PREG_UNMATCHED_AS_NULL) !== 1) {
        throw new \LogicException('Invalid decimal test observation: ' . $text);
    }

    $fraction = $parts[3] ?? '';
    $digits = $parts[2] . $fraction;
    if ($digits === '') {
        throw new \LogicException('Missing decimal digits');
    }
    $sign = $parts[1] === '-';
    $digits = ltrim($digits, '0');
    if ($digits === '') {
        return [$sign, '0', 0];
    }
    $significand = rtrim($digits, '0');
    $scale = (int) ($parts[4] ?? '0') - strlen($fraction) + strlen($digits) - strlen($significand);

    return [$sign, $significand, $scale];
}

/** Assert the native result type as part of the bit-pattern observation. */
function floatResultBits(mixed $value): string
{
    if (!is_float($value)) {
        throw new \LogicException('Expected float result, got ' . get_debug_type($value));
    }

    return bin2hex(pack('E', $value));
}

/**
 * Construct an object payload from a synthetic state using PHP's actual
 * serialization of the state entries. Execute the public restoration path,
 * rather than creating an uninitialized instance via reflection.
 *
 * @template T of object
 * @param class-string<T> $class
 * @return T
 */
function restoreNumericPayload(string $class, array $state): object
{
    $serialized = serialize($state);
    $entries = substr($serialized, strpos($serialized, '{') + 1, -1);
    $payload = sprintf('O:%d:"%s":%d:{%s}', strlen($class), $class, count($state), $entries);

    return unserialize($payload, ['allowed_classes' => [$class]]);
}
