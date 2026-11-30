<?php

declare(strict_types=1);

namespace Componenta\Number\Tests\Support;

use Componenta\Number\Exception\NumberDivisionByZeroException;
use Componenta\Number\Exception\NumberDomainException;
use Componenta\Number\Exception\NumberOverflowException;
use Componenta\Number\FloatMath;
use Componenta\Number\Number;

/** @return array{string, ?string} */
function classifyPowerResult(callable $operation): array
{
    try {
        $value = $operation();
        if (is_int($value)) {
            return ['int', (string) $value];
        }
        if (!is_float($value) || !is_finite($value)) {
            throw new \RuntimeException('Expected a finite native numeric result.');
        }

        return ['float', bin2hex(pack('E', $value))];
    } catch (NumberOverflowException) {
        return ['overflow', null];
    } catch (NumberDivisionByZeroException) {
        return ['division_by_zero', null];
    } catch (NumberDomainException) {
        return ['domain', null];
    }
}

/** @return \Generator<int, array{mixed, mixed, string}> */
function nativePowerOracleCases(string $group): \Generator
{
    $fixture = json_decode(
        file_get_contents(__DIR__.'/../Fixtures/native-power-oracle.json'),
        true,
        flags: JSON_THROW_ON_ERROR,
    )[PHP_INT_SIZE * 8];

    foreach ($fixture[$group] as $i => [$base, $exponent, $kind, $expectedNative, $expectedFloat]) {
        $a = (int) $base;
        $b = $kind === 'int' ? (int) $exponent : (float) $exponent;
        $label = "$group/$i/$base/$exponent/$kind";
        $number = new Number($a);

        // A float-only API converts the integer base at the call boundary;
        // Number retains the original native bits. These expected results
        // are derived separately, not from either public implementation.
        yield [classifyPowerResult(fn () => $number->power($b)->value), $expectedNative, "$label Number"];
        yield [classifyPowerResult(fn () => FloatMath::power((float) $a, $b)), $expectedFloat, "$label FloatMath"];

        // Include wrapped exponents and verify immutability without
        // repeating every expensive large-power evaluation.
        if ($i % 7 === 0) {
            $wrapped = new Number($b);
            yield [classifyPowerResult(fn () => $number->power($wrapped)->value), $expectedNative, "$label wrapped exponent"];
            yield [$number->value, $a, "$label unchanged base"];
            yield [$wrapped->value, $b, "$label unchanged exponent"];
        }
    }
}
