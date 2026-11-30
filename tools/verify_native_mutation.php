<?php

declare(strict_types=1);

// Run in a fresh native PHP process. The optional mutated class is
// preloaded by PHP before this script and the normal autoloader.
require __DIR__.'/bootstrap.php';
require __DIR__.'/../tests/Support/UnsignedDecimalOracle.php';
require_once __DIR__.'/../tests/Support/DyadicOracle.php';
require_once __DIR__.'/../tests/Support/DyadicBoundaryOracle.php';

use function Componenta\Number\Tests\Support\binaryProductCases;
use function Componenta\Number\Tests\Support\dyadicBoundaryCases;
use function Componenta\Number\Tests\Support\dyadicOracleCases;
use function Componenta\Number\Tests\Support\dyadicZeroCases;
use function Componenta\Number\Tests\Support\unsignedDecimalCases;

function nativeMutationCases(string $path): \Generator
{
    if ($path === 'src/Internal/UnsignedDecimal.php') {
        foreach (['arithmetic', 'factors', 'division', 'products', 'correction'] as $group) {
            yield from unsignedDecimalCases($group);
        }
    } elseif ($path === 'src/Internal/UnsignedBinary.php') {
        foreach (['unsigned', 'linear', 'division'] as $group) {
            yield from dyadicOracleCases($group);
        }
        yield from binaryProductCases();
    } elseif ($path === 'src/Internal/DyadicArithmetic.php') {
        foreach (['decompose', 'sum', 'product', 'magnitude', 'productBound', 'rootBound', 'ratio', 'root'] as $group) {
            yield from dyadicOracleCases($group);
        }
        yield from dyadicZeroCases();
        foreach (['ratio', 'rootBound', 'root', 'rootEstimate', 'rootSeed'] as $group) {
            yield from dyadicBoundaryCases($group);
        }
    } else {
        throw new \LogicException('Unsupported mutation replay path.');
    }
}

if (PHP_INT_SIZE !== 4) {
    fwrite(STDERR, "Expected actual 32-bit PHP.\n");
    exit(3);
}
$count = 0;
try {
    foreach (nativeMutationCases($argv[1] ?? '') as [$actual, $expected, $label]) {
        ++$count;
        if ($actual !== $expected) {
            echo json_encode(['status' => 'mismatch', 'label' => $label, 'checks' => $count], JSON_THROW_ON_ERROR), PHP_EOL;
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
