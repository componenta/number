<?php

declare(strict_types=1);

// Run in a fresh native PHP process. The optional mutated class is
// preloaded by PHP before this script and the normal autoloader.
require __DIR__.'/bootstrap.php';
require __DIR__.'/../tests/Support/UnsignedDecimalOracle.php';
require_once __DIR__.'/../tests/Support/DyadicOracle.php';
require_once __DIR__.'/../tests/Support/DyadicBoundaryOracle.php';
require_once __DIR__.'/../tests/Support/DecimalRepresentationOracle.php';
require_once __DIR__.'/../tests/Support/PercentageZeroOracle.php';
require_once __DIR__.'/../tests/Support/PercentageFloorOracle.php';
require_once __DIR__.'/../tests/Support/NativeComparisonOracle.php';
require_once __DIR__.'/../tests/Support/ArithmeticCompletion.php';
require_once __DIR__.'/../tests/Support/AggregateNativeOracle.php';
require_once __DIR__.'/../tests/Support/IntegerPromotionOracle.php';
require_once __DIR__.'/../tests/Support/PowerIntervalOracle.php';
require_once __DIR__.'/../tests/Support/SequenceGridOracle.php';
require_once __DIR__.'/../tests/Support/LongDecimalBoundaryOracle.php';
require_once __DIR__.'/../tests/Support/NativePowerOracle.php';
require_once __DIR__.'/../tests/Support/IntervalOracle.php';
require_once __DIR__.'/../tests/Support/DivisibilityToleranceOracle.php';
require_once __DIR__.'/native_replay_paths.php';

use function Componenta\Number\Tests\Support\binaryProductCases;
use function Componenta\Number\Tests\Support\dyadicBoundaryCases;
use function Componenta\Number\Tests\Support\dyadicOracleCases;
use function Componenta\Number\Tests\Support\dyadicZeroCases;
use function Componenta\Number\Tests\Support\unsignedDecimalCases;
use function Componenta\Number\Tests\Support\explicitZeroExponentCases;
use function Componenta\Number\Tests\Support\percentageZeroCases;
use function Componenta\Number\Tests\Support\percentageFloorCases;
use function Componenta\Number\Tests\Support\nativeComparisonCases;
use function Componenta\Number\Tests\Support\arithmeticCompletionCases;
use function Componenta\Number\Tests\Support\aggregateNativeCases;
use function Componenta\Number\Tests\Support\integerPromotionCases;
use function Componenta\Number\Tests\Support\powerIntervalContractCases;
use function Componenta\Number\Tests\Support\nativePowerOracleCases;
use function Componenta\Number\Tests\Support\sequenceOracleCases;
use function Componenta\Number\Tests\Support\divisibilityToleranceCases;
use function Componenta\Number\Tests\Support\roundedDivisibilityCases;
use function Componenta\Number\Tests\Support\roundedDivisibilityVectors;
use function Componenta\Number\Tests\Support\sequenceGridCases;
use function Componenta\Number\Tests\Support\longDecimalBoundaryCases;

function nativeMutationCases(string $path): \Generator
{
    if ($path === 'src/IntegerMath.php') {
        foreach (['native-limit', 'coarse', 'division'] as $group) {
            yield from integerPromotionCases($group);
        }
    } elseif ($path === 'src/NumberParser.php') {
        foreach (['length', 'significant', 'compensated', 'grammar', 'scaled'] as $group) {
            yield from longDecimalBoundaryCases($group);
        }
    } elseif ($path === 'src/NumericAggregate.php') {
        yield from aggregateNativeCases();
    } elseif ($path === 'src/NumericComparator.php') {
        yield from nativeComparisonCases();
    } elseif ($path === 'src/Percentage.php') {
        yield from percentageZeroCases();
        foreach (['decimal', 'boundary', 'limits', 'scientific', 'nativeProducts'] as $group) {
            foreach (['-1', '3', '17', '0'] as $precision) {
                yield from percentageFloorCases($group, $precision);
            }
        }
    } elseif ($path === 'src/Internal/UnsignedDecimal.php') {
        yield from arithmeticCompletionCases('decimal');
        foreach (['arithmetic', 'factors', 'division', 'products', 'correction'] as $group) {
            yield from unsignedDecimalCases($group);
        }
    } elseif ($path === 'src/Internal/UnsignedBinary.php') {
        yield from arithmeticCompletionCases('binary');
        foreach (['unsigned', 'linear', 'division'] as $group) {
            yield from dyadicOracleCases($group);
        }
        yield from binaryProductCases();
    } elseif ($path === 'src/Internal/DyadicArithmetic.php') {
        yield from arithmeticCompletionCases('dyadic');
        foreach (['decompose', 'sum', 'product', 'magnitude', 'productBound', 'rootBound', 'ratio', 'root'] as $group) {
            yield from dyadicOracleCases($group);
        }
        yield from dyadicZeroCases();
        foreach (['ratio', 'rootBound', 'root', 'rootEstimate', 'rootSeed'] as $group) {
            yield from dyadicBoundaryCases($group);
        }
    } elseif ($path === 'src/Internal/NumericValueComparator.php') {
        yield from explicitZeroExponentCases();
    } elseif ($path === 'src/Internal/Binary64Arithmetic.php') {
        yield from percentageZeroCases();
        yield from sequenceGridCases();
        foreach (['finite', 'exception', 'prefix'] as $group) {
            yield from sequenceOracleCases('float', $group);
        }
        foreach (['ordinary', 'range', 'huge', 'fractional'] as $group) {
            yield from nativePowerOracleCases($group);
        }
        foreach (['-1', '3'] as $precision) {
            yield from divisibilityToleranceCases($precision);
        }
        foreach (roundedDivisibilityVectors() as $row) {
            yield from roundedDivisibilityCases(...$row);
        }
    } elseif ($path === 'src/Internal/PowerInterval.php') {
        // Keep the guarded completion checks before the larger fixtures.
        yield from arithmeticCompletionCases('power');
        yield from powerIntervalContractCases(oneCheckPerInput: true);
    } else {
        throw new \LogicException('Unsupported mutation replay path.');
    }
}

// The i386 replay retains its strict default. The independent
// selected-fault verifier can also run the same contracts on 64-bit PHP.
$width = 4;
if (($argv[1] ?? '') === '--width=8') {
    $width = 8;
    array_splice($argv, 1, 1);
}
if (PHP_INT_SIZE !== $width) {
    fwrite(STDERR, 'Expected actual ' . ($width * 8) . "-bit PHP.\n");
    exit(3);
}

$path = $argv[1] ?? '';
$class = in_array($path, numberNativeReplayPaths(), true)
    ? 'Componenta\\Number\\' . str_replace('/', '\\', substr($path, 4, -4))
    : null;
$expectedFile = $argv[2] ?? dirname(__DIR__) . '/' . $path;
$expectedHash = $argv[3] ?? null;
if ($class === null || ($expectedHash !== null && hash_file('sha256', $expectedFile) !== $expectedHash)) {
    fwrite(STDERR, "Mutation replay source identity mismatch.\n");
    exit(3);
}
// A mutation that accidentally omits its class must not silently run
// the original class from the autoloader and be reported as surviving.
if ($expectedHash !== null && !class_exists($class, false)) {
    fwrite(STDERR, "Expected the mutated class to be preloaded.\n");
    exit(3);
}
$reflection = new \ReflectionClass($class);
if ($reflection->getFileName() !== realpath($expectedFile)) {
    fwrite(STDERR, "Mutation replay loaded a different class source.\n");
    exit(3);
}

$count = 0;
try {
    foreach (nativeMutationCases($path) as [$actual, $expected, $label]) {
        ++$count;
        if ($actual !== $expected) {
            echo json_encode(['status' => 'mismatch', 'label' => $label, 'checks' => $count,
                'expected' => $expected, 'actual' => $actual], JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION), PHP_EOL;
            exit(1);
        }
    }
} catch (\Throwable $error) {
    echo json_encode(['status' => 'error', 'type' => get_class($error),
        'message' => substr($error->getMessage(), 0, 240), 'checks' => $count],
        JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE), PHP_EOL;
    exit(2);
}
echo json_encode(['status' => 'passed', 'checks' => $count], JSON_THROW_ON_ERROR), PHP_EOL;
