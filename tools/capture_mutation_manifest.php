<?php

declare(strict_types=1);

// Loaded only by the parent Pest command via auto_prepend_file.
// Never run this capture in an individual mutated test process.
$destination = getenv('NUMBER_MUTATION_MANIFEST');
if ($destination === false || getenv('PEST_MUTATION_TESTING') !== false
    || !in_array('--mutate', $_SERVER['argv'] ?? [], true)) {
    return;
}

register_shutdown_function(static function () use ($destination): void {
    // Use the existing completed repository, not a second mutation run.
    // The Python report validator rejects missing or inconsistent results.
    if (!class_exists(\Pest\Mutate\MutationSuite::class, false)) {
        return;
    }
    $root = getcwd() . DIRECTORY_SEPARATOR;
    $entries = [];
    foreach (\Pest\Mutate\MutationSuite::instance()->repository->all() as $collection) {
        foreach ($collection->tests() as $test) {
            $mutation = $test->mutation;
            $absolute = $mutation->file->getRealPath();
            if ($absolute === false || !str_starts_with($absolute, $root)) {
                throw new \RuntimeException('Mutation outside repository.');
            }
            $path = substr($absolute, strlen($root));
            $status = $test->result()->value;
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

            // Only replay width-dependent arithmetic mutations not
            // already killed on 64-bit. Select from the original node
            // span; include both decimal-limb alternatives.
            if ($status !== 'tested' && in_array($path, [
                'src/Internal/UnsignedDecimal.php',
                'src/Internal/UnsignedBinary.php',
                'src/Internal/DyadicArithmetic.php',
            ], true)) {
                $lines = file($absolute);
                if ($lines === false) {
                    throw new \RuntimeException('Unable to read mutation source.');
                }
                $span = implode('', array_slice($lines, $mutation->startLine - 1,
                    $mutation->endLine - $mutation->startLine + 1));
                if (preg_match('/PHP_INT_SIZE|1_000_000_000|10_000/', $span) === 1) {
                    $entry['source'] = $source;
                }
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
