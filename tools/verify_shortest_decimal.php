<?php

declare(strict_types=1);

require __DIR__.'/bootstrap.php';

use Componenta\Number\Number;
use Componenta\Number\NumberParser;

// Fixed precision is supplied through CLI configuration. In that mode the
// driver must not call disabled INI functions, and must verify the active
// restriction instead of silently running an unrestricted process.
$fixedPrecision = $argv[1] ?? null;
$disabled = $argv[2] ?? '';
if ($fixedPrecision === null) {
    $previous = ini_get('serialize_precision');
    $precisions = ['-1', '3', '17'];
} else {
    if (!in_array($fixedPrecision, ['-1', '3', '17'], true)) {
        throw new RuntimeException('Invalid fixed serialization precision.');
    }
    foreach (explode(',', $disabled) as $function) {
        if (!in_array($function, ['ini_get', 'ini_set'], true) || function_exists($function)) {
            throw new RuntimeException('Expected an actually disabled INI function: ' . $function);
        }
    }
    if (function_exists('ini_get') && ini_get('serialize_precision') !== $fixedPrecision) {
        throw new RuntimeException('Expected the requested CLI precision.');
    }
    $precisions = [$fixedPrecision];
    $previous = null;
}
try {
    while (($line = fgets(STDIN)) !== false) {
        $hex = trim($line);
        if (strlen($hex) !== 16 || strspn($hex, '0123456789abcdef') !== 16) {
            throw new RuntimeException('Invalid binary64 oracle input.');
        }
        $bytes = hex2bin($hex);
        $value = unpack('Evalue', $bytes)['value'];
        if (!is_finite($value)) {
            throw new RuntimeException('Expected a finite binary64 value.');
        }
        $texts = [];
        foreach ($precisions as $precision) {
            if ($fixedPrecision === null && ini_set('serialize_precision', $precision) === false) {
                throw new RuntimeException('Unable to set oracle precision.');
            }
            $text = (string) new Number($value);
            $parsed = NumberParser::parse($text);
            if (!is_float($parsed) || pack('E', $parsed) !== $bytes
                || (function_exists('ini_get') && ini_get('serialize_precision') !== $precision)) {
                throw new RuntimeException("Public numeric text round trip failed: $hex at $precision");
            }
            $texts[] = $text;
        }
        echo $hex, "\t", implode("\t", $texts), PHP_EOL;
    }
} finally {
    if ($fixedPrecision === null) {
        ini_set('serialize_precision', (string) $previous);
    }
}
