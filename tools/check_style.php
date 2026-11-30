<?php

declare(strict_types=1);

// Repository baseline; deliberately not a claim of full PSR-12 conformance.
$root = dirname(__DIR__);
$errors = [];
$count = 0;

foreach (['src', 'tests', 'tools', 'benchmarks'] as $directory) {
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(
        $root . '/' . $directory,
        FilesystemIterator::SKIP_DOTS,
    ));

    foreach ($iterator as $file) {
        if (!$file->isFile() || $file->getExtension() !== 'php') {
            continue;
        }

        $name = substr($file->getPathname(), strlen($root) + 1);
        $source = file_get_contents($file->getPathname());
        if ($source === false) {
            $errors[] = "$name: unreadable file";
            continue;
        }
        ++$count;

        if (!preg_match('/\A<\?php\n+declare\(strict_types=1\);/', $source)) {
            $errors[] = "$name: require strict_types immediately after the opening tag";
        }
        if (str_contains($source, "\r")) {
            $errors[] = "$name: use LF line endings";
        }
        if (!str_ends_with($source, "\n")) {
            $errors[] = "$name: missing final newline";
        }
        if (preg_match('/^[ \t]*\t/m', $source)) {
            $errors[] = "$name: use spaces for indentation";
        }
        if (preg_match('/[ \t]+$/m', $source)) {
            $errors[] = "$name: trailing whitespace";
        }
    }
}

if ($errors !== []) {
    fwrite(STDERR, implode(PHP_EOL, $errors) . PHP_EOL);
    exit(1);
}

printf("PHP style baseline passed for %d files.\n", $count);
