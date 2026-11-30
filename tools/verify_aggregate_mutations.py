#!/usr/bin/env python3
"""Require exact public-contract mismatches for selected aggregate faults.

This independent diagnostic does not change the Pest score or count
crashes, warnings or timeouts as killed numerical mutants.
"""
import hashlib
import json
from pathlib import Path
import subprocess
import tempfile

from verify_aggregate_oracle import encode, expected

ROOT = Path(__file__).resolve().parents[1]
TARGET = ROOT / 'src/NumericAggregate.php'
ORACLE = ROOT / 'tools/verify_aggregate_oracle.php'
MARKER = 'NUMBER_AGGREGATE_MISMATCH '


def run(rows, source=None):
    command = ['php']
    if source is not None:
        command += ['-d', f'auto_prepend_file={source}']
    command += [str(ORACLE)]
    if source is not None:
        command += [str(source), hashlib.sha256(source.read_bytes()).hexdigest()]
    return subprocess.run(command, input=json.dumps(rows), text=True, capture_output=True,
                          cwd=ROOT, timeout=30, check=False)


def main():
    width = int(subprocess.check_output(['php', '-r', 'echo PHP_INT_SIZE * 8;'], text=True, cwd=ROOT))
    if width not in (32, 64):
        raise RuntimeError(f'Unsupported native integer width: {width}')
    near_one = 1.0 + 2.0**-52
    boundary = [(1 << (width - 2)) + 1, 3, 0.5]
    cases = (
        ('lost native batch multiplication', '$pending *= $word;', '$pending = $word;',
         'product', [3, 5, 7], None),
        ('lost final native batch', 'if (!$exhausted && $pending !== 1) {', 'if (false) {',
         'product', [3], None),
        ('lost earlier native batch', '$bits = UnsignedBinary::multiply($bits, decbin($pending));\n                        $pending = $word;',
         '$bits = decbin($pending);\n                        $pending = $word;',
         'product', [3]*100 + [2.0**-100], None),
        ('exclusive final coefficient limit', '$exhausted = strlen($bits) > $maxCoefficientBits;',
         '$exhausted = strlen($bits) >= $maxCoefficientBits;', 'product', boundary, width),
        ('default limit decreased', 'DEFAULT_MAX_PRODUCT_BITS = 65536;', 'DEFAULT_MAX_PRODUCT_BITS = 65535;',
         'product', [near_one]*1260 + [32769, 2.0**-15], None),
        ('default limit increased', 'DEFAULT_MAX_PRODUCT_BITS = 65536;', 'DEFAULT_MAX_PRODUCT_BITS = 65537;',
         'product', [near_one]*1260 + [65537, 2.0**-16], None),
        ('lost signed zero product', '$floating ? ($negative ? -0.0 : 0.0) : 0', '$floating ? 0.0 : 0',
         'product', [-0.0, 2], None),
        ('rounded intermediate sum in mean', 'return DyadicArithmetic::quotient($total, DyadicArithmetic::decompose($count));',
         'return DyadicArithmetic::quotient($total, DyadicArithmetic::ONE) / $count;',
         'average', [1.0, 2.0**-53, 0.0], None),
        ('replaced first tied extremum', '=== $direction)', '!== -$direction)',
         'min', [-0.0, 0.0], None),
        ('reversed product exponent', '$low += $scale;', '$low -= $scale;',
         'product', [2.0, 0.5, 2.0], None),
        ('truncated fractional accumulator operand', '&& floor($number) === $number))) {', '))) {',
         'sum', [0.5, 0.25], None),
        ('included exclusive native upper bound', '$number < -(float) PHP_INT_MIN', '$number <= -(float) PHP_INT_MIN',
         'sum', [float(1 << (width-1)), -(1 << (width-1)), 1], None),
        ('accepted float below native minimum', '$number >= (float) PHP_INT_MIN', '$number >= -PHP_FLOAT_MAX',
         'sum', [-(1 << (width-1)) * 2.0, (1 << (width-1))-1, 1], None),
        ('restored stale native value after exact cancellation', '$native = 0;\n                    $exact = null;', '$exact = null;',
         'sum', [7, 0.125, -7, -0.125, 3], None),
        ('reset nonzero exact sum', 'if ($exact[0] === 0) {', 'if ($exact[0] !== 0) {',
         'average', [0.125, 0.25, 0.5], None),
    )
    if width == 32:
        cases += (
            ('lost pending coefficient before wide binary64 factor',
             '$bits = UnsignedBinary::multiply($bits, decbin($pending));\n                        $pending = 1;',
             '$pending = 1;', 'product', [3, near_one, 0.5], None),
            ('lost wide binary64 coefficient', '$bits = UnsignedBinary::multiply($bits, $factor);',
             '$bits = $bits;', 'product', [near_one, 0.5], None),
        )
    rows = [[method, [encode(x) for x in values], budget, expected(method, values, budget, width)]
            for _, _, _, method, values, budget in cases]
    original = TARGET.read_text(encoding='utf-8')
    baseline = run(rows)
    if baseline.returncode != 0 or baseline.stderr:
        raise RuntimeError(f'Unmodified aggregate baseline failed: {baseline.stdout}\n{baseline.stderr}')
    # The workspace-local directory remains visible inside the i386 CI wrapper.
    with tempfile.TemporaryDirectory(prefix='.number-aggregate-faults-', dir=ROOT) as temp:
        for index, (label, before, after, *_rest) in enumerate(cases):
            if original.count(before) != 1 or before == after:
                raise RuntimeError(f'Stale or ambiguous aggregate fault: {label}')
            source = Path(temp) / f'fault-{index}.php'
            source.write_text(original.replace(before, after, 1), encoding='utf-8')
            result = run([rows[index]], source)
            lines = result.stderr.splitlines()
            if result.returncode != 1 or result.stdout or len(lines) != 1 or not lines[0].startswith(MARKER):
                raise RuntimeError(f'Expected an explicit mismatch for {label}:\n'
                                   f'exit={result.returncode}\n{result.stdout}\n{result.stderr}')
            row_index, method, actual, wanted = json.loads(lines[0][len(MARKER):])
            if row_index != 0 or method != rows[index][0] or wanted != rows[index][3] or actual == wanted:
                raise RuntimeError(f'Invalid numerical mismatch for {label}: {lines[0]}')
            print(f'Detected {label}: {actual} != {wanted}', flush=True)
    restored = run(rows)
    if restored.returncode != 0 or restored.stderr or restored.stdout != baseline.stdout:
        raise RuntimeError(f'Restored aggregate baseline failed: {restored.stdout}\n{restored.stderr}')
    print(f'{len(cases)} selected aggregate faults detected on {width}-bit PHP (separate from Pest score).')


if __name__ == '__main__':
    main()
