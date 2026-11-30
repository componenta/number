<?php

declare(strict_types=1);

require __DIR__.'/bootstrap.php';
require __DIR__.'/../tests/Support/ArithmeticCompletion.php';

use Componenta\Number\Tests\Support\ArithmeticDeadlineExceeded;

use function Componenta\Number\Tests\Support\arithmeticCompletionCases;
use function Componenta\Number\Tests\Support\guardedArithmeticCall;

if (in_array('--verify-guard', $argv, true)) {
    $observed = 0;
    set_error_handler(static function () use (&$observed): bool {
        ++$observed;
        return true;
    }, E_USER_WARNING);
    try {
        try {
            guardedArithmeticCall(fn () => trigger_error('Guard diagnostic probe', E_USER_WARNING));
            throw new RuntimeException('Expected an arithmetic diagnostic.');
        } catch (ErrorException $error) {
            if ($error->getMessage() !== 'Guard diagnostic probe' || $error->getSeverity() !== E_USER_WARNING) {
                throw $error;
            }
        }
        trigger_error('Restored handler probe', E_USER_WARNING);
        if ($observed !== 1) {
            throw new RuntimeException('Previous error handler was not restored.');
        }
    } finally {
        restore_error_handler();
    }

    // Only the fresh CI smoke process requires PCNTL. The shared
    // arithmetic tests remain usable on platforms without it.
    if (!function_exists('pcntl_alarm') || !function_exists('pcntl_signal_get_handler')
        || !function_exists('pcntl_async_signals') || pcntl_signal_get_handler(SIGALRM) !== SIG_DFL
        || pcntl_alarm(0) !== 0) {
        throw new RuntimeException('Expected an available PCNTL deadline for the guard smoke check.');
    }
    $previousAsync = pcntl_async_signals();
    try {
        guardedArithmeticCall(static function (): never {
            while (true) {}
        });
        throw new RuntimeException('Expected a bounded-operation deadline failure.');
    } catch (ArithmeticDeadlineExceeded) {
        // This is a liveness failure, not a numerical mismatch.
    }
    if (pcntl_signal_get_handler(SIGALRM) !== SIG_DFL || pcntl_async_signals() !== $previousAsync
        || pcntl_alarm(0) !== 0 || guardedArithmeticCall(fn () => 42) !== 42) {
        throw new RuntimeException('Deadline state was not restored.');
    }
    echo "Arithmetic guard smoke: diagnostic, deadline, and handler restoration verified.\n";
}

$count = 0;
foreach (['radix', 'integer', 'decimal', 'binary', 'dyadic', 'power'] as $group) {
    foreach (arithmeticCompletionCases($group) as [$actual, $expected, $label]) {
        if ($actual !== $expected) {
            throw new RuntimeException(json_encode([$label, $expected, $actual], JSON_THROW_ON_ERROR));
        }
        ++$count;
    }
}
printf("PHP %s (%d-bit): %d small arithmetic completion and exact-result checks passed.\n", PHP_VERSION, PHP_INT_SIZE * 8, $count);
