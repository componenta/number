#!/usr/bin/env python3
"""Require explicit public-contract failures for selected aggregate faults.

Numerical mismatches and PHP 8.5 out-of-range cast warnings are reported
separately. No warning, crash or timeout is counted as a numerical
mismatch, and neither diagnostic changes the Pest score.
"""
import hashlib
import json
import re
from pathlib import Path
import subprocess
import tempfile

from verify_aggregate_oracle import encode, expected

ROOT = Path(__file__).resolve().parents[1]
TARGET = ROOT / 'src/NumericAggregate.php'
ORACLE = ROOT / 'tools/verify_aggregate_oracle.php'
MARKER = 'NUMBER_AGGREGATE_MISMATCH '
DIAGNOSTIC = 'NUMBER_AGGREGATE_DIAGNOSTIC '
CAST_WARNING_CASES = frozenset({
    'included exclusive native upper bound',
    'accepted float below native minimum',
})
CAST_SITE = '$native = IntegerMath::add($native, (int) $number);'


def run(rows, source=None):
    command = ['php']
    if source is not None:
        command += ['-d', f'auto_prepend_file={source}']
    command += [str(ORACLE)]
    if source is not None:
        command += [str(source), hashlib.sha256(source.read_bytes()).hexdigest()]
    return subprocess.run(command, input=json.dumps(rows), text=True, capture_output=True,
                          cwd=ROOT, timeout=30, check=False)


def require_baseline(result, width, count):
    pattern = rf'PHP \S+ \({width}-bit\): {count} independent aggregate checks passed\.\n'
    if result.returncode != 0 or result.stderr or not re.fullmatch(pattern, result.stdout):
        raise RuntimeError(f'Aggregate baseline failed: {result.stdout}\n{result.stderr}')


def classify_fault(result, label, row, source):
    """Accept only the expected typed mismatch or precisely located cast warning."""
    lines = result.stderr.splitlines()
    if not result.stdout and len(lines) == 1:
        line = lines[0]
        if result.returncode == 1 and line.startswith(MARKER):
            row_index, method, actual, wanted = json.loads(line[len(MARKER):])
            if (type(row_index) is int and row_index == 0 and method == row[0]
                    and wanted == row[3] and actual != wanted and isinstance(actual, list)
                    and len(actual) == 2 and actual[0] in ('i', 'f', 'e')
                    and isinstance(actual[1], str) and actual[1]):
                return 'numerical mismatch', f'{actual} != {wanted}'
        if result.returncode == 2 and line.startswith(DIAGNOSTIC) and label in CAST_WARNING_CASES:
            index, method, severity, file, lineno, message = json.loads(line[len(DIAGNOSTIC):])
            source_lines = source.read_text(encoding='utf-8').splitlines()
            # PHP 8.5 emits E_WARNING (2) for the out-of-range explicit
            # cast. Require the exact mutant file and cast site; never
            # treat a generic PHP diagnostic as evidence of this defect.
            if (type(index) is int and index == 0 and method == row[0]
                    and type(severity) is int and severity == 2 and file == str(source.resolve())
                    and type(lineno) is int and 1 <= lineno <= len(source_lines)
                    and source_lines[lineno-1].strip() == CAST_SITE
                    and isinstance(message, str)
                    and re.fullmatch(r'The float [-+]?[0-9]+(?:\.[0-9]+)?(?:[Ee][-+]?[0-9]+)? is not representable as an int, cast occurred', message)):
                return 'out-of-range cast warning', message
    raise RuntimeError(f'Expected an explicit contract failure for {label}:\n'
                       f'exit={result.returncode}\n{result.stdout}\n{result.stderr}')


def fault_cases(width):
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
        ('lost signed zero product', '$floating ? $sign * 0.0 : 0', '$floating ? 0.0 : 0',
         'product', [-0.0, 2], None),
        ('rounded intermediate sum in mean',
         'return DyadicArithmetic::quotient(\n            is_int($total) ? DyadicArithmetic::decompose($total) : $total,\n            $denominator,\n        );',
         'return DyadicArithmetic::quotient(\n            is_int($total) ? DyadicArithmetic::decompose($total) : $total,\n            DyadicArithmetic::ONE,\n        ) / $count;',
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
        ('lost integer-preferred operand normalization',
         'if ($mode === NativeResultMode::PreferInteger && is_float($number)) {',
         'if (false) {', 'sum-prefer-integer', [2.0, 4], None),
        ('lost preferred finite overflow promotion',
         'return self::finish($total, $floating, $mode);',
         'return self::finish($total, $floating);',
         'sum-prefer-integer', [(1 << (width-1))-1, 1], None),
        ('lost preferred exact integral mean',
         'if ($mode === NativeResultMode::PreferInteger && !$floating) {',
         'if (false) {', 'average-prefer-integer', [2.0, 4.0], None),
        ('integer mean with original fractional operands',
         'if ($mode === NativeResultMode::PreferInteger && !$floating) {',
         'if ($mode === NativeResultMode::PreferInteger) {',
         'average-prefer-integer', [0.5, 1.5], None),
    )
    if width == 32:
        cases += (
            ('lost pending coefficient before wide binary64 factor',
             '$bits = UnsignedBinary::multiply($bits, decbin($pending));\n                        $pending = 1;',
             '$pending = 1;', 'product', [3, near_one, 0.5], None),
            ('lost wide binary64 coefficient', '$bits = UnsignedBinary::multiply($bits, $factor);',
             '$bits = $bits;', 'product', [near_one, 0.5], None),
        )
    return cases


def require_fault_anchors(original, cases):
    for label, before, after, *_ in cases:
        if original.count(before) != 1 or before == after:
            raise RuntimeError(f'Stale or ambiguous aggregate fault: {label}')


def main():
    width = int(subprocess.check_output(['php', '-r', 'echo PHP_INT_SIZE * 8;'], text=True, cwd=ROOT))
    cases = fault_cases(width)
    original = TARGET.read_text(encoding='utf-8')
    require_fault_anchors(original, cases)
    rows = [[method, [encode(x) for x in values], budget, expected(method, values, budget, width)]
            for _, _, _, method, values, budget in cases]
    baseline = run(rows)
    require_baseline(baseline, width, len(rows))
    counts = {'numerical mismatch': 0, 'out-of-range cast warning': 0}
    # The workspace-local directory remains visible inside the i386 CI wrapper.
    with tempfile.TemporaryDirectory(prefix='.number-aggregate-faults-', dir=ROOT) as temp:
        for index, (label, before, after, *_rest) in enumerate(cases):
            source = Path(temp) / f'fault-{index}.php'
            source.write_text(original.replace(before, after, 1), encoding='utf-8')
            result = run([rows[index]], source)
            kind, detail = classify_fault(result, label, rows[index], source)
            counts[kind] += 1
            print(f'Detected {label} ({kind}): {detail}', flush=True)
    restored = run(rows)
    require_baseline(restored, width, len(rows))
    print(f'{len(cases)} selected aggregate faults detected on {width}-bit PHP (separate from Pest score): '
          f'{counts["numerical mismatch"]} numerical mismatches, '
          f'{counts["out-of-range cast warning"]} out-of-range cast warnings.')


if __name__ == '__main__':
    main()
