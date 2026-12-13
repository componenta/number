#!/usr/bin/env python3
"""Verify selected real numerical-kernel faults on the actual PHP width.

The baseline and mutations execute in separate PHP processes with an
explicit preloaded source identity. A crash or timeout is not evidence
of a numerical mismatch. This check is separate from the Pest score.
"""
import hashlib
from pathlib import Path
import subprocess
import tempfile

from replay_native32_mutations import classify_result, validate_replay_count

ROOT = Path(__file__).resolve().parents[1]
DYADIC = 'src/Internal/DyadicArithmetic.php'
DECIMAL = 'src/Internal/UnsignedDecimal.php'
COMPARATOR = 'src/Internal/NumericValueComparator.php'
BINARY64 = 'src/Internal/Binary64Arithmetic.php'
POWER_INTERVAL = 'src/Internal/PowerInterval.php'
ZERO_EXPONENT = "if ($magnitude === '') {\n            return [0, '0'];"
FAULTS = (
    (BINARY64, 'zero percent loses its sign',
     'if ($a == 0 || $b == 0) {\n            // Multiplying by zero is safe and preserves the IEEE zero sign.',
     'if ($a == 0 || $b == 1) {\n            // Multiplying by zero is safe and preserves the IEEE zero sign.'),
    (BINARY64, 'use an overly coarse progression grid',
     '$grid = $state[0] === 0 ? $increment[2] : min($state[2], $increment[2]);',
     '$grid = $state[0] !== 0 ? $increment[2] : min($state[2], $increment[2]);'),
    (BINARY64, 'accept inexact progression above the exponent-1023 grid',
     '$bound = $grid >= 971 ? PHP_FLOAT_MAX : 2.0 ** ($grid + 53);',
     '$bound = $grid >= 970 ? PHP_FLOAT_MAX : 2.0 ** ($grid + 53);'),
    (BINARY64, 'prefer integer output for a nonintegral mixed progression',
     '$preferInteger = is_int($start) && is_int($step);\n        $homogeneousFloat =',
     '$preferInteger = is_int($start) || is_int($step);\n        $homogeneousFloat ='),
    (COMPARATOR, 'negative signed zero exponent', ZERO_EXPONENT,
     ZERO_EXPONENT.replace("[0, '0']", "[-1, '0']")),
    (COMPARATOR, 'positive signed zero exponent', ZERO_EXPONENT,
     ZERO_EXPONENT.replace("[0, '0']", "[1, '0']")),
    (DYADIC, 'restoring root equality',
     'UnsignedBinary::compare($remainder, $trial) >= 0',
     'UnsignedBinary::compare($remainder, $trial) > 0'),
    (DECIMAL, 'add-back carry equality',
     '$carry = (int) ($sum >= $base);',
     '$carry = (int) ($sum > $base);'),
    (DYADIC, 'incorrect zero identity',
     "public const array ZERO = [0, '0', 0];",
     "public const array ZERO = [1, '1', 0];"),
    (DYADIC, 'incorrect unit denominator',
     "public const array ONE = [1, '1', 0];",
     "public const array ONE = [1, '1', 1];"),
)


def run_contracts(width, path, source=None):
    command = ['php']
    if source is not None:
        digest = hashlib.sha256(source.read_bytes()).hexdigest()
        command += ['-d', f'auto_prepend_file={source}']
    command += [str(ROOT / 'tools/verify_native_mutation.php')]
    if width == '8':
        command.append('--width=8')
    command.append(path)
    if source is not None:
        command += [str(source), digest]
    result = subprocess.run(command, cwd=ROOT, capture_output=True,
                            text=True, timeout=30, check=False)
    return classify_result(result)


def verify_liveness_fault(width, directory):
    # This actual surviving Pest mutation reverses the root-loop
    # counter. Require the PHP test guard to signal nontermination;
    # neither a subprocess timeout nor an arbitrary crash is accepted.
    available = subprocess.check_output(
        ['php', '-r', "echo function_exists('pcntl_alarm') && function_exists('pcntl_signal') ? 'yes' : 'no';"],
        text=True, cwd=ROOT).strip()
    if available != 'yes':
        print('Kernel liveness fault probe skipped: PCNTL unavailable.', flush=True)
        return
    original = (ROOT / POWER_INTERVAL).read_text(encoding='utf-8')
    before = 'for ($step = 0; $step < $rootSteps; ++$step) {'
    after = 'for ($step = 0; $step < $rootSteps; --$step) {'
    if original.count(before) != 1:
        raise RuntimeError('Stale or ambiguous power-loop fault')
    baseline = run_contracts(width, POWER_INTERVAL)
    if baseline['status'] != 'passed':
        raise RuntimeError(f'Power-loop baseline failed: {baseline}')
    mutated = directory / 'liveness-fault.php'
    mutated.write_text(original.replace(before, after, 1), encoding='utf-8')
    outcome = run_contracts(width, POWER_INTERVAL, mutated)
    checks = outcome.get('checks')
    if (outcome['status'] != 'error'
            or outcome.get('type') != r'Componenta\Number\Tests\Support\ArithmeticDeadlineExceeded'
            or type(checks) is not int or not 0 <= checks < baseline['checks']):
        raise RuntimeError(f'Expected an explicit arithmetic deadline during a bounded case: {outcome}')
    restored = run_contracts(width, POWER_INTERVAL)
    if restored != baseline:
        raise RuntimeError(f'Power-loop baseline changed: {restored}')
    print(f'Detected nonterminating power root loop by PHP deadline on {int(width) * 8}-bit PHP '
          '(separate from numerical mismatches).', flush=True)


def main():
    width = subprocess.check_output(['php', '-r', 'echo PHP_INT_SIZE;'],
                                    text=True, cwd=ROOT).strip()
    if width not in ('4', '8'):
        raise RuntimeError(f'Unsupported actual PHP width: {width}')
    # Keep the temporary file under the workspace so the native-i386
    # read-only workspace mount can load the exact same source bytes.
    with tempfile.TemporaryDirectory(prefix='.number-kernel-faults-', dir=ROOT) as temp:
        directory = Path(temp)
        baselines = {}
        for path in sorted({fault[0] for fault in FAULTS}):
            baseline = run_contracts(width, path)
            if baseline['status'] != 'passed':
                raise RuntimeError(f'Kernel baseline failed for {path}: {baseline}')
            baselines[path] = baseline['checks']
        for index, (path, label, before, after) in enumerate(FAULTS):
            original = (ROOT / path).read_text(encoding='utf-8')
            if before == after or original.count(before) != 1:
                raise RuntimeError(f'Stale or ambiguous kernel mutation: {label}')
            source = directory / f'fault-{index}.php'
            source.write_text(original.replace(before, after, 1), encoding='utf-8')
            outcome = run_contracts(width, path, source)
            validate_replay_count(outcome, baselines[path])
            if outcome['status'] != 'mismatch':
                raise RuntimeError(f'Expected an explicit numerical mismatch for {label}: {outcome}')
            print(f"Detected {label}: {outcome['label']} on {int(width) * 8}-bit PHP", flush=True)
        verify_liveness_fault(width, directory)
        for path, count in baselines.items():
            restored = run_contracts(width, path)
            if restored['status'] != 'passed' or restored['checks'] != count:
                raise RuntimeError(f'Kernel baseline changed for {path}: {restored}')
    print(f'{len(FAULTS)} selected kernel faults detected by numerical assertions.')


if __name__ == '__main__':
    main()
