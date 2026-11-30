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
ZERO_EXPONENT = "if ($magnitude === '') {\n            return [0, '0'];"
FAULTS = (
    (BINARY64, 'zero percent loses its sign',
     'if ($a == 0.0 || $b == 0.0) {',
     'if ($a == 0.0 || $b == 1.0) {'),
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
        for path, count in baselines.items():
            restored = run_contracts(width, path)
            if restored['status'] != 'passed' or restored['checks'] != count:
                raise RuntimeError(f'Kernel baseline changed for {path}: {restored}')
    print(f'{len(FAULTS)} selected kernel faults detected by numerical assertions.')


if __name__ == '__main__':
    main()
