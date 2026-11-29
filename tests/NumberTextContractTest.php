<?php

declare(strict_types=1);

use Componenta\Number\Number;
use Componenta\Number\NumberParser;

it('round-trips the native type as well as the represented value through numeric text', function (): void {
    $previous = ini_get('serialize_precision');
    try {
        foreach (['-1','0','3','17'] as $precision) {
            ini_set('serialize_precision',$precision);
            foreach ([0,1,-1,PHP_INT_MIN,PHP_INT_MAX,0.0,-0.0,1.0,-1.0,42.0,1e15,1e20,1.25,5e-324,PHP_FLOAT_MAX] as $value) {
                $text = (string)new Number($value);
                $parsed = NumberParser::parse($text);
                if (is_float($value)) {
                    expect($parsed)->toBeFloat()
                        ->and(pack('E',$parsed))->toBe(pack('E',$value));
                } else {
                    expect($parsed)->toBe($value);
                }
            }
        }
    } finally {
        ini_set('serialize_precision',(string)$previous);
    }
});
