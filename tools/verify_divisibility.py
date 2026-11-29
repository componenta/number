#!/usr/bin/env python3
"""Independent exact decimal and binary64 quotient-tolerance oracle."""
import argparse
from fractions import Fraction
import json
import math
from pathlib import Path
import random
import subprocess


def vectors(samples):
    rng = random.Random(19031)
    rows = []
    for divisor in (3., 7., .1, .125, 1.0000000000000002, 5e-324, 2.2250738585072014e-308, 1e290):
        for integer in (1, 2, 3, 10, 100, 2**20, 2**40, 2**48, 2**50, 2**51, 2**52, 2**53-2, 2**53-1, 2**53):
            value = divisor * integer
            if math.isfinite(value) and value:
                for neighbor in (value, math.nextafter(value, 0), math.nextafter(value, math.inf)):
                    if math.isfinite(neighbor):
                        rows.append((divisor, neighbor))
    for i in range(samples):
        divisor = math.ldexp(rng.uniform(1, 2), rng.randint(-1074, 970))
        integer = rng.randint(1, 2**rng.randint(1, 53))
        value = divisor * integer
        if not divisor or not math.isfinite(value) or not value:
            continue
        if i % 3:
            value = math.nextafter(value, rng.choice([0, math.inf]))
        if math.isfinite(value):
            rows.append((divisor * (-1 if i % 2 else 1), value * (-1 if i % 4 < 2 else 1)))
    return rows


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--samples', type=int, default=8000)
    args = parser.parse_args()
    if not 1 <= args.samples <= 100000:
        parser.error('--samples must be in [1,100000]')
    rows = vectors(args.samples)
    result = subprocess.run(
        ['php', '-d', 'serialize_precision=-1', str(Path(__file__).with_suffix('.php'))],
        input=json.dumps(rows), text=True, check=True, capture_output=True,
    )
    for (divisor, value), line in zip(rows, result.stdout.splitlines(), strict=True):
        strict, approximate, decimal_divisor, decimal_value = json.loads(line)
        # Use the runtime's canonical decimal spelling, then independently
        # perform exact decimal division in Fraction. The binary quotient
        # uses the exact IEEE represented operands, not the decimal strings.
        expected_strict = (Fraction(decimal_value) / Fraction(decimal_divisor)).denominator == 1
        quotient = abs(Fraction(value) / Fraction(divisor))
        integer = round(quotient)
        tolerance = min(Fraction(1e-9), Fraction(2)**-49 * max(1, quotient))
        expected_approximate = expected_strict or (
            0 < quotient <= 2**53 and integer >= 1 and abs(quotient-integer) <= tolerance
        )
        if (strict, approximate) != (expected_strict, expected_approximate):
            raise AssertionError((divisor, value, strict, approximate, expected_strict, expected_approximate))
    print(f'{len(rows)} independent exact and bounded divisibility checks passed.')


if __name__ == '__main__':
    main()
