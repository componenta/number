#!/usr/bin/env python3
"""Probe rounded powers near binary64 midpoints using independent Decimal bounds."""
import argparse
from decimal import Decimal, localcontext
from fractions import Fraction
import hashlib
import json
import math
from pathlib import Path
import random
import re
import struct
import subprocess
import sys
import tempfile

from verify_power import bits, rounded_power

ROOT = Path(__file__).resolve().parents[1]
TARGET = ROOT / 'src/Internal/Binary64Arithmetic.php'
RUNNER = ROOT / 'tools/verify_power_midpoints.php'
FALLBACK = '        $middle = DyadicArithmetic::sum([$lower, $upper]);'
GUARD = "        throw new \\RuntimeException('Power interval reached the precision cap on a midpoint probe.');"


def exact_root(value, degree):
    """Return an exact integer root if it exists, independently of PHP."""
    if value == 1 or degree == 1:
        return value
    if degree > value.bit_length():
        return None
    low, high = 1, 1 << ((value.bit_length() + degree - 1) // degree)
    while low <= high:
        middle = (low + high) // 2
        power = middle ** degree
        if power == value:
            return middle
        if power < value:
            low = middle + 1
        else:
            high = middle - 1
    return None


def expected(base, exponent):
    power = Fraction(exponent)
    fraction = Fraction(base)
    # Resolve exact dyadic halfway cases that a transcendental interval
    # cannot certify: an exact rational root followed by a bounded power.
    if fraction.numerator == 1 or fraction.denominator == 1:
        mantissa, order = math.frexp(base)
        if mantissa == 0.5:
            result = power * (order - 1)
            if result.denominator == 1:
                n = result.numerator
                return bits(math.inf if n > 1023 else 0.0 if n <= -1075 else 2.0 ** n)
    if abs(power.numerator) <= 2048 and power.denominator <= 64:
        numerator = exact_root(fraction.numerator, power.denominator)
        denominator = exact_root(fraction.denominator, power.denominator)
        if numerator is not None and denominator is not None:
            exact = Fraction(numerator, denominator) ** power.numerator
            try:
                return bits(float(exact))
            except OverflowError:
                return bits(math.inf)
    return rounded_power(base, exponent)


def vectors(samples):
    rng = random.Random(531704)
    tiny = 2.0 ** -1074
    maximum = sys.float_info.max
    bases = [math.nextafter(1.0, 0.0), math.nextafter(1.0, 2.0), 0.75,
             1.5, 2.0, 4.0, 16.0, 81.0, tiny, maximum]
    # Midpoints on both sides of one, at the subnormal/normal boundary,
    # at the overflow threshold and throughout the exponent range.
    edges = [0.0, tiny, 2 * tiny, math.nextafter(sys.float_info.min, 0.0),
             math.nextafter(1.0, 0.0), 1.0, math.nextafter(1.0, 2.0), maximum]
    pairs = [(base, edge) for base in bases for edge in edges]
    for _ in range(samples):
        base = rng.choice(bases) if rng.randrange(2) else math.ldexp(rng.uniform(1, 2), rng.randrange(-1073, 1024))
        # Construct a finite positive binary64 value directly from bits.
        edge = struct.unpack('>d', ((rng.randrange(2047) << 52) | rng.getrandbits(52)).to_bytes(8, 'big'))[0]
        if base != 1.0 and math.isfinite(base):
            pairs.append((base, edge))
    rows = {}
    with localcontext() as context:
        context.prec = 180
        for base, lower in pairs:
            upper = math.nextafter(lower, math.inf)
            midpoint = (Fraction(lower) + Fraction(upper)) / 2 if math.isfinite(upper) else Fraction(maximum) + Fraction(2)**970
            target = Decimal(midpoint.numerator) / Decimal(midpoint.denominator)
            center = float(target.ln() / Decimal.from_float(base).ln())
            for exponent in (math.nextafter(center, -math.inf), center, math.nextafter(center, math.inf)):
                if math.isfinite(exponent):
                    rows[bits(base), bits(exponent)] = expected(base, exponent)
    # Small exact rational powers and explicit midpoint ties.
    for base, exponent in ((100000001.0, 2.0), (100000003.0, 2.0),
                           (2.0, -1075.0), (4.0, -537.5), (81.0, 0.25),
                           (16.0, -0.75), (2.0, 1024.0)):
        rows[bits(base), bits(exponent)] = expected(base, exponent)
    return [[a, b, result] for (a, b), result in rows.items()]


def run(rows, source=None):
    command = ['php']
    if source is not None:
        command += ['-d', f'auto_prepend_file={source}']
    command += [str(RUNNER)]
    if source is not None:
        command += [str(source), hashlib.sha256(source.read_bytes()).hexdigest()]
    result = subprocess.run(command, input=json.dumps(rows), text=True, cwd=ROOT,
                            capture_output=True, timeout=180, check=False)
    pattern = rf'PHP \S+ \((32|64)-bit\): {2 * len(rows)} exact power midpoint checks passed\.\n'
    if result.returncode != 0 or result.stderr or not re.fullmatch(pattern, result.stdout):
        raise RuntimeError(f'Power midpoint oracle failed:\n{result.stdout}\n{result.stderr}')
    print(result.stdout, end='', flush=True)
    return result.stdout


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--samples', type=int, default=128)
    args = parser.parse_args()
    if not 0 <= args.samples <= 2000:
        parser.error('--samples must be in [0,2000]')
    rows = vectors(args.samples)
    baseline = run(rows)
    original = TARGET.read_text(encoding='utf-8')
    if original.count(FALLBACK) != 1:
        raise RuntimeError('Stale power precision-cap probe')
    # Keep the instrumented copy visible to the native i386 Docker wrapper.
    with tempfile.TemporaryDirectory(prefix='.number-power-cap-', dir=ROOT) as temp:
        source = Path(temp) / 'Binary64Arithmetic.php'
        source.write_text(original.replace(FALLBACK, GUARD + '\n' + FALLBACK, 1), encoding='utf-8')
        if run(rows, source) != baseline:
            raise RuntimeError('Guarded power probe used a different runtime or check count')
    print(f'{len(rows)} power midpoint cases certified without the precision-cap fallback.')


if __name__ == '__main__':
    main()
