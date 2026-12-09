#!/usr/bin/env python3
"""Independent binary64 percentage overflow/underflow boundary oracle."""
import argparse
from fractions import Fraction
import json
import math
from pathlib import Path
import random
import re
import struct
import subprocess


def vectors(samples):
    rng = random.Random(29021)
    maximum = float.fromhex('0x1.fffffffffffffp1023')
    minimum = float.fromhex('0x1.0000000000000p-1022')
    unit = math.ulp(0.0)
    rows = []

    def neighbors(value):
        if not math.isfinite(value):
            return
        yield value
        for direction in (-math.inf, math.inf):
            adjacent = value
            for _ in range(3):
                adjacent = math.nextafter(adjacent, direction)
                yield adjacent

    for i in range(samples):
        b = math.ldexp(rng.uniform(1, 2), rng.randint(-1022, 1023))
        for operation in ('of', 'ratio'):
            for boundary in (maximum, unit, 2*unit, minimum):
                target = (Fraction(boundary)*100/Fraction(b)
                          if operation == 'of' else Fraction(boundary)*Fraction(b)/100)
                try:
                    a = float(target)
                except OverflowError:
                    continue
                for x in neighbors(a):
                    if not math.isfinite(x) or x == 0.0:
                        continue
                    # Include both signs, including negative exact underflow.
                    lhs = -x if i % 2 else x
                    rhs = -b if i % 4 >= 2 else b
                    exact = (Fraction(lhs)*Fraction(rhs)/100 if operation == 'of'
                             else Fraction(lhs)*100/Fraction(rhs))
                    try:
                        expected = float(exact)
                    except OverflowError:
                        expected = math.inf
                    rows.append([operation, repr(lhs), repr(rhs),
                                 struct.pack('>d', expected).hex() if math.isfinite(expected) else None])
    # Normal operands, including large and tiny ratios with a finite result.
    ordinary = random.Random(92341)
    for _ in range(samples * 3):
        a = math.ldexp(ordinary.uniform(-1, 1), ordinary.randint(-1020, 1023))
        b = math.ldexp(ordinary.uniform(-1, 1), ordinary.randint(-1020, 1023))
        if a == 0.0 or b == 0.0:
            continue
        for operation in ('of', 'ratio'):
            exact = (Fraction(a)*Fraction(b)/100 if operation == 'of'
                     else Fraction(a)*100/Fraction(b))
            try:
                expected = struct.pack('>d', float(exact)).hex()
            except OverflowError:
                expected = None
            rows.append([operation, repr(a), repr(b), expected])
    return rows


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--samples', type=int, default=200)
    args = parser.parse_args()
    if not 1 <= args.samples <= 3000:
        parser.error('--samples must be in [1,3000]')
    rows = vectors(args.samples)
    if not rows:
        raise RuntimeError('No percentage-boundary oracle cases generated')
    result = subprocess.run(['php', str(Path(__file__).with_suffix('.php'))],
                            input=json.dumps(rows), text=True, capture_output=True,
                            check=False, timeout=180)
    if result.returncode != 0:
        raise RuntimeError(f'Percentage-boundary driver failed (exit={result.returncode}): '
                           f'{result.stderr[:1000]}{result.stdout[:1000]}')
    if result.stderr:
        raise RuntimeError(f'Unexpected percentage-boundary diagnostics: {result.stderr[:1000]}')
    summary = re.fullmatch(r'PHP \S+: (\d+) independent percentage-boundary checks passed\.\n',
                           result.stdout)
    if summary is None or int(summary.group(1)) != len(rows):
        raise RuntimeError(f'Incomplete percentage-boundary verification: expected {len(rows)} checks, '
                           f'got {result.stdout[:1000]!r}')
    print(result.stdout, end='')


if __name__ == '__main__':
    main()
