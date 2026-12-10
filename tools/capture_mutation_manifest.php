<?php

declare(strict_types=1);

// Pest passes a literal quoted filter to workers. The child command uses
// an argument array, so those quotes do not act as shell delimiters.
if (getenv('PEST_MUTATION_TESTING') !== false) {
    $arguments = [];
    foreach ($_SERVER['argv'] as $argument) {
        if (str_starts_with($argument, '--processes=')) {
            continue;
        }
        if (str_starts_with($argument, '--filter="') && str_ends_with($argument, '"')) {
            $argument = '--filter='.substr($argument, 10, -1);
        }
        $arguments[] = $argument;
    }
    $_SERVER['argv'] = $arguments;
    require __DIR__.'/record_mutation_worker.php';
    return;
}

$destination = getenv('NUMBER_MUTATION_MANIFEST');
if ($destination === false || !in_array('--mutate', $_SERVER['argv'] ?? [], true)) {
    return;
}

require_once __DIR__.'/../vendor/autoload.php';
require_once __DIR__.'/PrepareMutationSuite.php';
\Pest\Mutate\Event\Facade::instance()->registerSubscribers(new \Componenta\Number\Tools\PrepareMutationSuite());

function confirmedCompilerError(string $path): ?string
{
    $lint = new \Symfony\Component\Process\Process([PHP_BINARY, '-n', '-l', $path], timeout: 10);
    $lint->run();
    $diagnostic = trim($lint->getErrorOutput()."\n".$lint->getOutput());
    if ($lint->isSuccessful() || $lint->hasBeenSignaled()
        || !str_contains($diagnostic, 'Errors parsing '.$path)
        || preg_match('/^(?:PHP )?(?:Fatal|Parse) error:/m', $diagnostic) !== 1) {
        return null;
    }
    return $diagnostic;
}

register_shutdown_function(static function () use ($destination): void {
    // Use the existing completed repository, not a second mutation run.
    // The Python report validator rejects missing or inconsistent results.
    if (!class_exists(\Pest\Mutate\MutationSuite::class, false)) {
        return;
    }
    $root = getcwd() . DIRECTORY_SEPARATOR;
    $workerProcess = new \ReflectionProperty(\Pest\Mutate\MutationTest::class, 'process');
    $entries = [];
    $compileFailures = [];
    $workerFailures = [];
    foreach (\Pest\Mutate\MutationSuite::instance()->repository->all() as $collection) {
        foreach ($collection->tests() as $test) {
            $mutation = $test->mutation;
            $absolute = $mutation->file->getRealPath();
            if ($absolute === false || !str_starts_with($absolute, $root)) {
                throw new \RuntimeException('Mutation outside repository.');
            }
            $path = str_replace(DIRECTORY_SEPARATOR, '/', substr($absolute, strlen($root)));
            $status = $test->result()->value;
            $source = $mutation->modifiedSource();
            $sourceHash = hash('sha256', $source);
            if ($status === 'tested' || $status === 'untested') {
                // Pest maps every unsuccessful worker exit to a kill. Verify
                // the actual PHPUnit result and the source it exercised.
                $process = $workerProcess->getValue($test);
                $output = $process->getOutput();
                $matched = preg_match_all('/^NUMBER_MUTATION_WORKER (\{[^\r\n]+\})\r?$/m', $output, $matches);
                $result = $matched === 1 ? json_decode($matches[1][0], true) : null;
                if ($process->hasBeenSignaled()
                    || !is_int($result['tests'] ?? null) || $result['tests'] < 1
                    || ($result['source_sha256'] ?? null) !== $sourceHash
                    || ($result['failed'] ?? null) !== ($status === 'tested')) {
                    $compileError = $status === 'tested' && !$process->hasBeenSignaled()
                        ? confirmedCompilerError($mutation->modifiedSourcePath) : null;
                    if ($compileError !== null) {
                        $compileFailures[] = ['ordinal' => count($entries), 'source' => $source, 'diagnostic' => $compileError];
                    } else {
                        $workerFailures[] = [
                            'ordinal' => count($entries),
                            'id' => $test->getId(),
                            'path' => $path,
                            'status' => $status,
                            'exit_code' => $process->getExitCode(),
                            'result' => $result,
                            'output' => substr($output, -1500),
                            'error' => substr($process->getErrorOutput(), -1500),
                        ];
                    }
                }
            }
            $entry = [
                'ordinal' => count($entries),
                'id' => $test->getId(),
                'path' => $path,
                'line' => $mutation->startLine,
                'end_line' => $mutation->endLine,
                'mutator' => $mutation->mutator::name(),
                'status' => $status === 'none' ? 'pending' : $status,
                'seconds' => $test->duration(),
                'timeout_diff' => $status === 'timeout' ? $mutation->diff : null,
                'source' => null,
                'source_sha256' => $sourceHash,
            ];

            // Retain every survivor of the numerical kernels for actual
            // native-width replay, including calculations that use values
            // selected elsewhere rather than referring to PHP_INT_SIZE.
            if ($status !== 'tested' && in_array($path, [
                'src/Internal/UnsignedDecimal.php',
                'src/Internal/UnsignedBinary.php',
                'src/Internal/DyadicArithmetic.php',
                'src/Internal/PowerInterval.php',
                'src/NumericAggregate.php',
                'src/Percentage.php',
                'src/NumericComparator.php',
            ], true)) {
                $entry['source'] = $source;
            }
            $entries[] = $entry;
        }
    }

    $lockHash = hash_file('sha256', $root . 'composer.lock');
    if ($lockHash === false) {
        throw new \RuntimeException('Unable to verify the mutation dependency lock.');
    }
    $manifest = [
        'plugin_version' => \Composer\InstalledVersions::getPrettyVersion('pestphp/pest-plugin-mutate'),
        'php_version' => PHP_VERSION,
        'php_int_size' => PHP_INT_SIZE,
        'lock_sha256' => $lockHash,
        'entries' => $entries,
        'compile_failures' => $compileFailures,
        'worker_failures' => $workerFailures,
    ];
    $payload = json_encode($manifest, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
    if (file_put_contents($destination, $payload . PHP_EOL) === false) {
        throw new \RuntimeException('Unable to write mutation manifest.');
    }
    if ($workerFailures !== []) {
        fwrite(STDERR, 'Pest workers without verified results: '.count($workerFailures).PHP_EOL);
    }
});
