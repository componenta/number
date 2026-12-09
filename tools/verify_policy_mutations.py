#!/usr/bin/env python3
"""Verify selected mathematical policy faults even on uncovered declarations.

This independent fault-injection check does not alter the Pest score or
remove any generated mutation. Run each fault in a fresh PHP process in
an isolated copy, and require a numerical assertion failure, not a crash.
"""
from pathlib import Path
import json
import re
import shutil
import subprocess
import tempfile

ROOT = Path(__file__).resolve().parents[1]
TARGET = Path('src/Divisor.php')
MARKER = 'NUMBER_POLICY_MISMATCH '
# The +1 mutation of 2**53 rounds to the same binary64 constant.
# Test a genuinely different upper limit instead of treating it as killed.
MUTATIONS = (
    ('default limit decreased', 'DEFAULT_MAX_INPUT_LENGTH = 4096;', 'DEFAULT_MAX_INPUT_LENGTH = 4095;'),
    ('default limit increased', 'DEFAULT_MAX_INPUT_LENGTH = 4096;', 'DEFAULT_MAX_INPUT_LENGTH = 4097;'),
    ('maximum quotient decreased', 'MAXIMUM_QUOTIENT = 9_007_199_254_740_992.0;',
     'MAXIMUM_QUOTIENT = 9_007_199_254_740_991.0;'),
    ('maximum quotient increased', 'MAXIMUM_QUOTIENT = 9_007_199_254_740_992.0;',
     'MAXIMUM_QUOTIENT = 18_014_398_509_481_984.0;'),
    ('absolute tolerance removed', 'ABSOLUTE_TOLERANCE = 1.0e-9;', 'ABSOLUTE_TOLERANCE = 0.0;'),
    ('absolute tolerance relaxed', 'ABSOLUTE_TOLERANCE = 1.0e-9;', 'ABSOLUTE_TOLERANCE = 1.000000001;'),
    ('relative tolerance decreased', 'RELATIVE_TOLERANCE = 8.0 * PHP_FLOAT_EPSILON;',
     'RELATIVE_TOLERANCE = 7.0 * PHP_FLOAT_EPSILON;'),
    ('relative tolerance increased', 'RELATIVE_TOLERANCE = 8.0 * PHP_FLOAT_EPSILON;',
     'RELATIVE_TOLERANCE = 9.0 * PHP_FLOAT_EPSILON;'),
    ('relative tolerance inverted', 'RELATIVE_TOLERANCE = 8.0 * PHP_FLOAT_EPSILON;',
     'RELATIVE_TOLERANCE = 8.0 / PHP_FLOAT_EPSILON;'),
    # The compatibility mode is separately selectable and deliberately
    # accepts native reconstruction equality. These are semantic faults,
    # not changes to implementation details or test execution paths.
    ('rounded mode replaced by strict', 'if ($useRoundedQuotient) {', 'if (false) {'),
    ('strict mode replaced by rounded', 'if ($useRoundedQuotient) {', 'if (true) {'),
    ('rounded zero candidate allowed',
     'if ($nearest == 0.0) {\n                return false;\n            }',
     'if (false) {\n                return false;\n            }'),
    ('rounded reconstruction omitted',
     'if (($nearest * $divisor) === $value) {\n                return true;\n            }',
     'if (false) {\n                return true;\n            }'),
    ('rounded relative tolerance narrowed',
     'PHP_FLOAT_EPSILON * max(1.0, abs($quotient)) * 8',
     'PHP_FLOAT_EPSILON * max(1.0, abs($quotient)) * 7'),
    ('rounded relative tolerance widened',
     'PHP_FLOAT_EPSILON * max(1.0, abs($quotient)) * 8',
     'PHP_FLOAT_EPSILON * max(1.0, abs($quotient)) * 9'),
    ('rounded tolerance incorrectly selects larger cap',
     'min(self::ABSOLUTE_TOLERANCE, PHP_FLOAT_EPSILON',
     'max(self::ABSOLUTE_TOLERANCE, PHP_FLOAT_EPSILON'),
    ('rounded inclusive boundary excluded',
     'return abs($quotient - $nearest) <= $tolerance;',
     'return abs($quotient - $nearest) < $tolerance;'),
    ('rounded tolerance discarded',
     'return abs($quotient - $nearest) <= $tolerance;',
     'return false;'),

)


def run_oracle(root):
    return subprocess.run(['php', str(root / 'tools/verify_numeric_policy.php')],
                          cwd=root, text=True, capture_output=True, timeout=30, check=False)


def main():
    # The native i386 runner mounts only the checkout; keep isolated sources inside it.
    with tempfile.TemporaryDirectory(prefix='.number-policy-mutations-', dir=ROOT) as directory:
        root = Path(directory)
        shutil.copytree(ROOT / 'src', root / 'src')
        for path in ('tools/bootstrap.php', 'tools/verify_numeric_policy.php',
                     'tests/Support/NumericPolicyOracle.php',
                     'tests/Support/DivisibilityToleranceOracle.php'):
            destination = root / path
            destination.parent.mkdir(parents=True, exist_ok=True)
            shutil.copyfile(ROOT / path, destination)
        target = root / TARGET
        original = target.read_text(encoding='utf-8')
        baseline = run_oracle(root)
        if (baseline.returncode != 0 or baseline.stderr
                or not re.fullmatch(r'PHP \S+ \((32|64)-bit\): [1-9]\d* exact numerical policy checks passed\.\n', baseline.stdout)):
            raise RuntimeError(f'Unmodified baseline failed:\n{baseline.stdout}\n{baseline.stderr}')
        print(baseline.stdout, end='', flush=True)
        for label, before, after in MUTATIONS:
            if original.count(before) != 1 or before == after:
                raise RuntimeError(f'Mutation is stale or ambiguous: {label}')
            try:
                target.write_text(original.replace(before, after, 1), encoding='utf-8')
                result = run_oracle(root)
            finally:
                target.write_text(original, encoding='utf-8')
            lines = result.stderr.splitlines()
            if (result.returncode != 1 or result.stdout or len(lines) != 1
                    or not lines[0].startswith(MARKER)):
                raise RuntimeError(f'Expected an explicit numerical mismatch for {label}:\n'
                                   f'exit={result.returncode}\n{result.stdout}\n{result.stderr}')
            mismatch = json.loads(lines[0][len(MARKER):])
            if (not isinstance(mismatch, list) or len(mismatch) != 4
                    or not isinstance(mismatch[0], str) or not mismatch[0]
                    or json.dumps(mismatch[-2], sort_keys=True) == json.dumps(mismatch[-1], sort_keys=True)):
                raise RuntimeError(f'Invalid numerical mismatch for {label}: {mismatch!r}')
            print(f'Detected {label}: {lines[0][len(MARKER):]}', flush=True)
        restored = run_oracle(root)
        if restored.returncode != 0 or restored.stderr or restored.stdout != baseline.stdout:
            raise RuntimeError(f'Restored baseline failed:\n{restored.stdout}\n{restored.stderr}')
        print(f'{len(MUTATIONS)} selected policy faults detected by numerical assertions.')


if __name__ == '__main__':
    main()
