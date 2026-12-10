<?php

declare(strict_types=1);

// Standalone child process: use the real source even when Composer/Pest
// is not bootstrapped, and forward an active Pest mutation to this process.
require __DIR__.'/../../tools/bootstrap.php';

use Componenta\Number\Number;

if (function_exists('ini_get')) {
    throw new RuntimeException('Expected an actually disabled ini_get function.');
}

$original = getenv('PEST_MUTATION_TESTING');
$replacement = getenv('PEST_MUTATION_FILE');
if ($original !== false || $replacement !== false) {
    $root = realpath(__DIR__.'/../../src');
    $original = $original === false ? false : realpath($original);
    $replacement = $replacement === false ? false : realpath($replacement);
    if ($root === false || $original === false || $replacement === false
        || !str_starts_with($original, $root.DIRECTORY_SEPARATOR)
        || !str_ends_with($original, '.php') || !is_file($replacement)) {
        throw new RuntimeException('Invalid child mutation source.');
    }
    $class = 'Componenta\\Number\\'.str_replace(DIRECTORY_SEPARATOR, '\\', substr($original, strlen($root) + 1, -4));
    spl_autoload_register(static function (string $requested) use ($class, $replacement): void {
        if ($requested === $class) {
            require $replacement;
        }
    }, prepend: true);
}

$rows = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
if (!is_array($rows) || !array_is_list($rows) || $rows === []) {
    throw new RuntimeException('Expected binary64 inputs.');
}
$texts = [];
foreach ($rows as $bits) {
    if (!is_string($bits) || strlen($bits) !== 16 || strspn($bits, '0123456789abcdef') !== 16) {
        throw new RuntimeException('Invalid binary64 input.');
    }
    $value = unpack('Evalue', hex2bin($bits))['value'];
    $texts[] = (string) new Number($value);
}
echo json_encode($texts, JSON_THROW_ON_ERROR), PHP_EOL;
