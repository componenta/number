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
    return;
}

$destination = getenv('NUMBER_MUTATION_MANIFEST');
if ($destination === false || !in_array('--mutate', $_SERVER['argv'] ?? [], true)) {
    return;
}

require_once __DIR__.'/../vendor/autoload.php';
require_once __DIR__.'/PrepareMutationSuite.php';
\Pest\Mutate\Event\Facade::instance()->registerSubscribers(new \Componenta\Number\Tools\PrepareMutationSuite());

register_shutdown_function(static function () use ($destination): void {
    // Use the existing completed repository, not a second mutation run.
    // The Python report validator rejects missing or inconsistent results.
    if (!class_exists(\Pest\Mutate\MutationSuite::class, false)) {
        return;
    }
    $root = getcwd() . DIRECTORY_SEPARATOR;
    $workerProcess = new \ReflectionProperty(\Pest\Mutate\MutationTest::class, 'process');
    $entries = [];
    foreach (\Pest\Mutate\MutationSuite::instance()->repository->all() as $collection) {
        foreach ($collection->tests() as $test) {
            $mutation = $test->mutation;
            $absolute = $mutation->file->getRealPath();
            if ($absolute === false || !str_starts_with($absolute, $root)) {
                throw new \RuntimeException('Mutation outside repository.');
            }
            $path = str_replace(DIRECTORY_SEPARATOR, '/', substr($absolute, strlen($root)));
            $status = $test->result()->value;
            if ($status === 'tested' || $status === 'untested') {
                // Pest maps every unsuccessful worker exit to a kill. Require
                // the worker's own test summary before accepting its result.
                $process = $workerProcess->getValue($test);
                $output = preg_replace('/\e\[[0-?]*[ -\/]*[@-~]/', '', $process->getOutput());
                $outcome = $status === 'tested' ? 'failed' : 'passed';
                if ($process->hasBeenSignaled()
                    || preg_match('/^\h*Tests:\h+.*\b[1-9]\d* '.$outcome.'\b/m', $output) !== 1) {
                    throw new \RuntimeException('Pest worker did not report '.$outcome.' tests for mutation '.$test->getId());
                }
            }
            $source = $mutation->modifiedSource();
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
                'source_sha256' => hash('sha256', $source),
            ];

            // Retain every survivor of the numerical kernels for actual
            // native-width replay, including calculations that use values
            // selected elsewhere rather than referring to PHP_INT_SIZE.
            if ($status !== 'tested' && in_array($path, [
                'src/Internal/UnsignedDecimal.php',
                'src/Internal/UnsignedBinary.php',
                'src/Internal/DyadicArithmetic.php',
                'src/NumericAggregate.php',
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
    $payload = json_encode([
        'plugin_version' => \Composer\InstalledVersions::getPrettyVersion('pestphp/pest-plugin-mutate'),
        'php_version' => PHP_VERSION,
        'php_int_size' => PHP_INT_SIZE,
        'lock_sha256' => $lockHash,
        'entries' => $entries,
    ], JSON_THROW_ON_ERROR);
    if (file_put_contents($destination, $payload . PHP_EOL) === false) {
        throw new \RuntimeException('Unable to write mutation manifest.');
    }
});
