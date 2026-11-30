<?php

declare(strict_types=1);

require __DIR__.'/bootstrap.php';

use Componenta\Number\Number;
use Componenta\Number\NumberParser;

$previous = ini_get('serialize_precision');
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
        foreach (['-1', '3', '17'] as $precision) {
            ini_set('serialize_precision', $precision);
            $text = (string) new Number($value);
            $parsed = NumberParser::parse($text);
            if (!is_float($parsed) || pack('E', $parsed) !== $bytes
                || ini_get('serialize_precision') !== $precision) {
                throw new RuntimeException("Public numeric text round trip failed: $hex at $precision");
            }
            $texts[] = $text;
        }
        echo $hex, "\t", implode("\t", $texts), PHP_EOL;
    }
} finally {
    ini_set('serialize_precision', (string) $previous);
}
