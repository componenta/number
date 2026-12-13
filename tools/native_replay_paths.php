<?php

declare(strict_types=1);

/** @return list<string> Exact source paths supported by native mutation replay. */
function numberNativeReplayPaths(): array
{
    $json = file_get_contents(__DIR__ . '/native-replay-paths.json');
    if ($json === false) {
        throw new RuntimeException('Unable to read native replay paths.');
    }
    $paths = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
    if (!is_array($paths) || !array_is_list($paths) || $paths === []) {
        throw new RuntimeException('Invalid native replay path registry.');
    }
    foreach ($paths as $path) {
        if (!is_string($path) || preg_match('~\Asrc/(?:[A-Za-z][A-Za-z0-9]*/)*[A-Za-z][A-Za-z0-9]*\.php\z~', $path) !== 1) {
            throw new RuntimeException('Invalid native replay path.');
        }
    }
    if (count(array_unique($paths)) !== count($paths)) {
        throw new RuntimeException('Duplicate native replay path.');
    }
    return $paths;
}
