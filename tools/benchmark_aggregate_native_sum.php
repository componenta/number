<?php

declare(strict_types=1);

use Componenta\Number\NativeResultMode;
use Componenta\Number\NumericAggregate;
use Componenta\Number\NumberParser;
use Componenta\Number\FloatMath;

function aggregateBenchmarkEncode(int|float $value): array
{
    return is_int($value) ? ['i', (string) $value] : ['f', bin2hex(pack('E', $value))];
}

function aggregateBenchmarkWorker(string $root, bool $opcache, string $suite): array
{
    $root = realpath($root);
    if ($root === false) {
        throw new RuntimeException('Invalid source directory.');
    }
    $status = opcache_get_status(false);
    if (($status !== false) !== $opcache || ($status !== false && ($status['jit']['enabled'] ?? false))) {
        throw new RuntimeException('Unexpected OPcache or JIT state.');
    }
    require $root . '/tools/bootstrap.php';
    $class = match ($suite) {
        'aggregate' => NumericAggregate::class,
        'parser' => NumberParser::class,
        'power' => FloatMath::class,
        default => throw new InvalidArgumentException('Unknown benchmark suite.'),
    };
    $reflection = new ReflectionClass($class);
    if ($reflection->getFileName() !== $root . '/src/' . $reflection->getShortName() . '.php') {
        throw new RuntimeException('Incorrect benchmark source loaded.');
    }

    if ($suite === 'parser' && PHP_INT_SIZE !== 8) {
        throw new RuntimeException('Parser timing fixtures require 64-bit PHP; native-width correctness is checked separately.');
    }
    if ($suite === 'aggregate') {
        $prefer = NativeResultMode::PreferInteger;
        $workloads = [
            ['sum-empty', 'sum', [], null, 0, 15000],
            ['sum-one', 'sum', [42], null, 42, 15000],
            ['sum-4', 'sum', [1, 2, -3, 9], null, 9, 12000],
            ['sum-32', 'sum', range(-15, 16), null, 16, 3000],
            ['sum-1024', 'sum', range(1, 1024), null, 524800, 150],
            ['sum-integral-floats', 'sum', [10.0, 12.0, -2.0, 1.0], null, 21.0, 6000],
            ['sum-preferred-floats', 'sum', [10.0, 12.0, -2.0, 1.0], $prefer, 21, 6000],
            ['sum-fractional', 'sum', [0.125, 0.25, 0.5, -0.125], null, 0.75, 1500],
            ['sum-overflow-cancel', 'sum', [PHP_INT_MAX, 1, -1], null, PHP_INT_MAX, 1000],
            ['average-4', 'average', [1, 2, -3, 9], null, 2.25, 5000],
            ['average-32', 'average', range(-15, 16), null, 0.5, 2000],
            ['average-preferred', 'average', [3, 5, 7, 9], $prefer, 6, 3000],
            ['average-preferred-floats', 'average', [2.0, 4.0, 6.0], $prefer, 4, 3000],
            ['average-preferred-fractional', 'average', [1, 2], $prefer, 1.5, 3000],
            ['average-preferred-fractional-input', 'average', [0.5, 1.5], $prefer, 1.0, 1000],
            ['average-preferred-exact-overflow', 'average', [PHP_INT_MAX, PHP_INT_MAX], $prefer, PHP_INT_MAX, 1000],
            ['average-fractional', 'average', [0.125, 0.25, 0.5, -0.125], null, 0.1875, 1000],
        ];
    } elseif ($suite === 'parser') {
        // Literal expectations and exact integer/power-of-two identities
        // are independent of both parser implementations.
        $workloads = [
            ['scale-int-si', 'scaleDecimal', '12345', '1000', 12345000, 15000],
            ['scale-int-iec', 'scaleDecimal', '12345', '1024', 12641280, 15000],
            ['scale-signed-int', 'scaleDecimal', "\t-00042", '3', -126, 15000],
            ['scale-int-zero', 'scaleDecimal', '-0', '1000', 0, 15000],
            ['scale-int-wide-fit', 'scaleDecimal', (string) intdiv(PHP_INT_MAX, 10), '10', intdiv(PHP_INT_MAX, 10) * 10, 10000],
            ['scale-int-overflow', 'scaleDecimal', (string) PHP_INT_MAX, '1024', 2.0 ** (PHP_INT_SIZE * 8 + 9), 5000],
            ['scale-fraction-si', 'scaleDecimal', '123.125', '1000', 123125.0, 15000],
            ['scale-fraction-iec', 'scaleDecimal', '123.125', '1024', 126080.0, 15000],
            ['whole-int', 'scaleDecimalToInt', '12345', '1000', 12345000, 15000],
            ['whole-fraction', 'scaleDecimalToInt', '123.125', '1024', 126080, 15000],
            ['whole-exponent', 'scaleDecimalToInt', '1.25e2', '1024', 128000, 10000],
            ['scale-large-factor', 'scaleDecimal', '123', '10000000000000000000', 1.23e21, 5000],
        ];
    } else {
        // Independent rational binary64 rounding (integer powers) and
        // exact comparisons against squared/eighth-power rounding midpoints
        // (root powers). Keep the typed expectations independent of both workers.
        $workloads = [];
        foreach ([
            ['square-simple', 1.25, 2, '3ff9000000000000', 4000],
            ['cube-simple', 1.25, 3, '3fff400000000000', 4000],
            ['fourth-simple', 1.25, 4, '4003880000000000', 4000],
            ['square-wide', 1.23456789012345, 2, '3ff862f35e474f46', 3000],
            ['cube-wide', 1.23456789012345, 3, '3ffe1b58af0ea2cd', 2000],
            ['fourth-wide', 1.23456789012345, 4, '4002959f07474ca0', 1500],
            ['reciprocal', 1.23456789012345, -1, '3fe9eb8522a24027', 2000],
            ['negative-square', 1.23456789012345, -2, '3fe4fec573b41b55', 1500],
            ['negative-cube', 1.23456789012345, -3, '3fe10190960c3691', 1200],
            ['half-power', 1.23456789012345, 1.5, '3ff5f2a7d681f927', 800],
            ['negative-half', 1.23456789012345, -1.5, '3fe753f7d421b1be', 800],
            ['square-power-of-two', 2.0, 2, '4010000000000000', 4000],
            ['control-seventeen', 1.25, 17, '4046345785d8a000', 1000],
            ['control-fractional', 1.25, 0.125, '3ff073db98675159', 200],
            ['control-half-root', 1.25, 0.5, '3ff1e3779b97f4a8', 8000],
            ['control-wide-exponent', 2.0, 1023, '7fe0000000000000', 2000],
            ['square-negative-base', -1.23456789012345, 2.0, '3ff862f35e474f46', 15000],
            ['reciprocal-negative-base', -1.23456789012345, -1.0, 'bfe9eb8522a24027', 6000],
            ['square-smallest-subnormal-result', 2.0 ** -537, 2, '0000000000000001', 15000],
            ['reciprocal-subnormal-result', PHP_FLOAT_MAX, -1, '0004000000000000', 6000],
            ['control-unit-base', 1.0, 3, '3ff0000000000000', 30000],
            ['control-negative-zero', -0.0, 3, '8000000000000000', 30000],
        ] as [$name, $value, $exponent, $bits, $iterations]) {
            $expected = unpack('Evalue', hex2bin($bits))['value'];
            $workloads[] = [$name, 'power', $value, $exponent, $expected, $iterations];
        }
    }
    $result = [];
    foreach ($workloads as [$name, $method, $values, $mode, $expected, $iterations]) {
        $expected = aggregateBenchmarkEncode($expected);
        if (aggregateBenchmarkEncode($class::$method($values, $mode)) !== $expected) {
            throw new RuntimeException('Unexpected benchmark result: ' . $name);
        }
        for ($i = 0; $i < max(100, intdiv($iterations, 10)); ++$i) {
            $class::$method($values, $mode);
        }
        $start = hrtime(true);
        for ($i = 0; $i < $iterations; ++$i) {
            $value = $class::$method($values, $mode);
        }
        $elapsed = hrtime(true) - $start;
        if (aggregateBenchmarkEncode($value) !== $expected) {
            throw new RuntimeException('Unexpected timed result: ' . $name);
        }
        $result[$name] = $elapsed / $iterations;
    }
    return $result;
}

function aggregateBenchmarkProcess(string $root, bool $opcache, string $suite): array
{
    $process = proc_open([
        PHP_BINARY, '-d', 'opcache.enable_cli=' . (int) $opcache,
        '-d', 'opcache.jit=disable', '-d', 'opcache.jit_buffer_size=0',
        __FILE__, '--worker', $root, (string) (int) $opcache, $suite,
    ], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($process)) {
        throw new RuntimeException('Unable to start benchmark worker.');
    }
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    if (proc_close($process) !== 0 || $stderr !== '') {
        throw new RuntimeException('Benchmark worker failed: ' . $stderr);
    }
    return json_decode($stdout, true, flags: JSON_THROW_ON_ERROR);
}

function aggregateBenchmarkMedian(array $samples): float
{
    sort($samples, SORT_NUMERIC);
    $middle = intdiv(count($samples), 2);
    return count($samples) % 2 !== 0 ? $samples[$middle] : ($samples[$middle - 1] + $samples[$middle]) / 2;
}

if (($argv[1] ?? null) === '--worker') {
    set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
        throw new ErrorException($message, 0, $severity, $file, $line);
    });
    echo json_encode(aggregateBenchmarkWorker($argv[2], $argv[3] === '1', $argv[4]), JSON_THROW_ON_ERROR), PHP_EOL;
    exit;
}
if ($argc !== 3 && $argc !== 4) {
    throw new InvalidArgumentException('Usage: php tools/benchmark_aggregate_native_sum.php BASELINE CANDIDATE [aggregate|parser|power]');
}
$suite = $argv[3] ?? 'aggregate';
if (!in_array($suite, ['aggregate', 'parser', 'power'], true)) {
    throw new InvalidArgumentException('Unknown benchmark suite.');
}
$roots = ['baseline' => $argv[1], 'candidate' => $argv[2]];
foreach ([false, true] as $opcache) {
    $samples = [];
    for ($round = 0; $round < 8; ++$round) {
        $order = $round % 2 === 0 ? ['baseline', 'candidate'] : ['candidate', 'baseline'];
        $pair = [];
        foreach ($order as $variant) {
            $pair[$variant] = aggregateBenchmarkProcess($roots[$variant], $opcache, $suite);
        }
        if (array_keys($pair['baseline']) !== array_keys($pair['candidate'])) {
            throw new RuntimeException('Benchmark scenario mismatch.');
        }
        foreach ($pair['baseline'] as $name => $ns) {
            $candidate = $pair['candidate'][$name];
            $samples[$name]['baseline'][] = $ns;
            $samples[$name]['candidate'][] = $candidate;
            $samples[$name]['pairedPercent'][] = 100 * ($candidate / $ns - 1);
        }
    }
    foreach ($samples as $name => $sample) {
        $prefix = match ($suite) {
            'aggregate' => 'BENCH_AGGREGATE ',
            'parser' => 'BENCH_PARSER ',
            'power' => 'BENCH_POWER ',
        };
        echo $prefix, json_encode([
            'php' => PHP_VERSION,
            'integerBytes' => PHP_INT_SIZE,
            'opcache' => $opcache,
            'workload' => $name,
            'baselineMedianNs' => aggregateBenchmarkMedian($sample['baseline']),
            'candidateMedianNs' => aggregateBenchmarkMedian($sample['candidate']),
            'pairedMedianPercent' => aggregateBenchmarkMedian($sample['pairedPercent']),
            'pairedRangePercent' => [min($sample['pairedPercent']), max($sample['pairedPercent'])],
            'samples' => $sample,
        ], JSON_THROW_ON_ERROR), PHP_EOL;
    }
}
