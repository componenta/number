<?php

declare(strict_types=1);

use Componenta\Number\Exception\NumberDivisionByZeroException;
use Componenta\Number\Exception\NumberOverflowException;
use Componenta\Number\Number;

// Keep independent operations in separate test cases so a mutation in
// one operation need not repeat the full mixed arithmetic oracle.
it('matches independently generated native mixed arithmetic results and range classifications', function (string $selectedMethod): void {
    $fixture = json_decode(file_get_contents(__DIR__.'/Fixtures/mixed-arithmetic-oracle.json'), true, flags: JSON_THROW_ON_ERROR);
    $decode = static fn (string $kind, string $value): int|float => $kind === 'int'
        ? (int) $value : unpack('Evalue', hex2bin($value))['value'];
    foreach ($fixture['widths'][PHP_INT_SIZE * 8] as $row) {
        [$method, $ak, $av, $bk, $bv, $expected] = $row;
        if ($method !== $selectedMethod) {
            continue;
        }
        $a = new Number($decode($ak, $av));
        $b = $decode($bk, $bv);
        foreach ([$b, new Number($b)] as $operand) {
            try {
                $result = $a->$method($operand)->value;
                expect(is_float($result))->toBeTrue();
                $actual = bin2hex(pack('E', $result));
            } catch (NumberOverflowException) {
                $actual = 'overflow';
            } catch (NumberDivisionByZeroException) {
                $actual = 'division_by_zero';
            }
            expect($actual)->toBe($expected, json_encode($row, JSON_THROW_ON_ERROR));
        }
    }
})->with(['add', 'subtract', 'multiply', 'divide', 'remainder']);
