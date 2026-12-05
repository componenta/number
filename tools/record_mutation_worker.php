<?php

declare(strict_types=1);

use PHPUnit\TestRunner\TestResult\Facade as TestResult;

$sourceDirectory = realpath(__DIR__.'/../src').DIRECTORY_SEPARATOR;
$original = realpath((string) getenv('PEST_MUTATION_TESTING'));
$replacement = realpath((string) getenv('PEST_MUTATION_FILE'));
if ($original === false || $replacement === false || !str_starts_with($original, $sourceDirectory)
    || !str_ends_with($original, '.php')) {
    throw new RuntimeException('Invalid Number mutation source.');
}

// Number uses one PSR-4 declaration per file. Loading the replacement
// explicitly also works when Composer and Pest spell the same path differently.
$class = 'Componenta\\Number\\'.str_replace(DIRECTORY_SEPARATOR, '\\', substr($original, strlen($sourceDirectory), -4));
$loader = require __DIR__.'/../vendor/autoload.php';
$loader->addClassMap([$class => $replacement]);

register_shutdown_function(static function () use ($class, $sourceDirectory, $replacement): void {
    if (!class_exists(TestResult::class, false)) {
        return;
    }

    $result = TestResult::result();
    $loaded = class_exists($class, false) || interface_exists($class, false);
    $source = $loaded ? (new ReflectionClass($class))->getFileName() : false;
    $applicationWarning = false;
    foreach ([...$result->phpWarnings(), ...$result->warnings()] as $warning) {
        $file = realpath($warning->file());
        if ($file === $replacement || ($file !== false && str_starts_with($file, $sourceDirectory))) {
            $applicationWarning = true;
            break;
        }
    }

    $outcome = [
        'tests' => $result->numberOfTestsRun(),
        'source_sha256' => $source !== false && realpath($source) === $replacement
            ? hash_file('sha256', $replacement) : null,
        'failed' => $result->hasTestFailedEvents() || $result->hasTestErroredEvents() || $applicationWarning,
    ];
    fwrite(STDOUT, PHP_EOL.'NUMBER_MUTATION_WORKER '.json_encode($outcome, JSON_THROW_ON_ERROR).PHP_EOL);
});
