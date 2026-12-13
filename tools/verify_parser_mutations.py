#!/usr/bin/env python3
"""Replay selected mathematical parser faults independently of line coverage.

The results are a separate contract-sensitivity check, not an addition
to Pest's mutation score. In particular, changing the 800-digit cap by
one is not expected to change any correct binary64 rounding decision.
"""
from pathlib import Path
import json
import re
import shutil
import subprocess
import tempfile

ROOT = Path(__file__).resolve().parents[1]
TARGET = Path('src/NumberParser.php')
MARKER = 'NUMBER_PARSER_MISMATCH '
MUTATIONS = (
    ('discard distant nonzero tail',
     "$digits = substr($digits, 0, $limit) . ($sticky ? '1' : '');",
     "$digits = substr($digits, 0, $limit);"),
    ('insufficient significant digit retention',
     'ROUNDING_SIGNIFICANT_DIGITS = 800;',
     'ROUNDING_SIGNIFICANT_DIGITS = 700;'),
    ('reject finite values at maximum decimal order',
     "UnsignedDecimal::compare($orderMagnitude, '309') > 0",
     "UnsignedDecimal::compare($orderMagnitude, '308') > 0"),
    ('reject finite subnormal values',
     "UnsignedDecimal::compare($orderMagnitude, '323') > 0",
     "UnsignedDecimal::compare($orderMagnitude, '322') > 0"),
    ('lose negative decimal zero',
     """return str_starts_with(ltrim($value, " \\t\\n\\r\\v\\f"), '-') ? -0.0 : 0.0;""",
     'return 0.0;'),
    ('use native power-of-two conversion for long compensated literals',
     '$shortFloat = !$integerLexeme && strlen($value) <= self::LONG_FLOAT_INPUT_LENGTH;',
     '$shortFloat = !$integerLexeme && strlen($value) > self::LONG_FLOAT_INPUT_LENGTH;'),
    ('skip normalization of the long scaled coefficient',
     'return self::parseLongFloat($scaled, $allowUnderflow);',
     '// Fall through to the native cast.'),
    ('allow an oversized factor in decimal scaling',
     'strlen($value) + $factorLength <= self::NATIVE_DECIMAL_DIGITS',
     'strlen($value) - $factorLength <= self::NATIVE_DECIMAL_DIGITS'),
    ('allow an oversized factor in whole scaling',
     'strlen($value) + strlen($factor) <= self::NATIVE_DECIMAL_DIGITS',
     'strlen($value) - strlen($factor) <= self::NATIVE_DECIMAL_DIGITS'),
    ('divide instead of multiplying an exact integer coefficient',
     'IntegerMath::tryNativeResult($integer * (int) $factor)',
     'IntegerMath::tryNativeResult($integer / (int) $factor)'),
    ('narrow the arbitrary positive exponent before checking its range',
     """            $availableDigits = strlen((string) PHP_INT_MAX) - strlen($digits);
            // Reject an excessive scale before narrowing it to a native int.
            if ($availableDigits <= 0 || UnsignedDecimal::compare($scaleMagnitude, (string) $availableDigits) > 0) {
                return $checked ? throw new NumberOverflowException('Value exceeds the native integer range.') : null;
            }
            $digits .= str_repeat('0', (int) $scaleMagnitude);""",
     """            $nativeDigits = strlen((string) PHP_INT_MAX);
            if (strlen($digits) >= $nativeDigits) {
                return $checked ? throw new NumberOverflowException('Value exceeds the native integer range.') : null;
            }
            // The suffix is bounded even when the scale does not fit an int.
            // In that case PHP saturates the cast and the full suffix still
            // produces a magnitude that fromMagnitude rejects as overflow.
            $digits .= substr(str_repeat('0', $nativeDigits), 0, (int) $scaleMagnitude);"""),
)


def run_oracle(root):
    return subprocess.run(['php', str(root / 'tools/verify_long_decimal_boundaries.php')],
                          cwd=root, text=True, capture_output=True, timeout=30, check=False)


def main():
    # The native i386 runner mounts only the checkout; keep isolated sources inside it.
    with tempfile.TemporaryDirectory(prefix='.number-parser-mutations-', dir=ROOT) as directory:
        root = Path(directory)
        shutil.copytree(ROOT / 'src', root / 'src')
        for path in ('tools/bootstrap.php', 'tools/verify_long_decimal_boundaries.php',
                     'tests/Support/LongDecimalBoundaryOracle.php',
                     'tests/Fixtures/decimal-midpoint-oracle.json'):
            destination = root / path
            destination.parent.mkdir(parents=True, exist_ok=True)
            shutil.copyfile(ROOT / path, destination)
        target = root / TARGET
        original = target.read_text(encoding='utf-8')
        baseline = run_oracle(root)
        if (baseline.returncode != 0 or baseline.stderr
                or not re.fullmatch(r'PHP \S+ \((32|64)-bit\): [1-9]\d* exact long-decimal boundary checks passed\.\n', baseline.stdout)):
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
            if (not isinstance(mismatch, list) or len(mismatch) != 3
                    or not isinstance(mismatch[0], str) or not mismatch[0]
                    or json.dumps(mismatch[-2], sort_keys=True) == json.dumps(mismatch[-1], sort_keys=True)):
                raise RuntimeError(f'Invalid numerical mismatch for {label}: {mismatch!r}')
            print(f'Detected {label}: {lines[0][len(MARKER):]}', flush=True)
        restored = run_oracle(root)
        if restored.returncode != 0 or restored.stderr or restored.stdout != baseline.stdout:
            raise RuntimeError(f'Restored baseline failed:\n{restored.stdout}\n{restored.stderr}')
        print(f'{len(MUTATIONS)} selected parser faults detected by numerical assertions.')


if __name__ == '__main__':
    main()
