#!/usr/bin/env python3
"""Verify binary64 affine cancellation against exact rational arithmetic."""
import argparse
from fractions import Fraction
import json
import math
from pathlib import Path
import random
import struct
import subprocess


def vectors(samples):
    rng = random.Random(4923)
    rows = []

    def append(operation, arguments, value):
        rows.append([operation, [repr(x) for x in arguments], struct.pack('>d', float(value)).hex()])

    for _ in range(samples):
        source_scale = 2.0 ** rng.randint(-950, 950)
        target_scale = 2.0 ** rng.randint(-950, 950)
        low = rng.randint(-10, 10) * source_scale
        high = low + rng.randint(1, 20) * source_scale
        start = -rng.randint(1, 20) * target_scale
        end = rng.randint(1, 20) * target_scale
        # Solve for the mathematical zero and examine its nearest floats.
        a, b, c, d = map(Fraction, (low, high, start, end))
        crossing = float((a*d - b*c)/(d-c))
        for value in (crossing, math.nextafter(crossing, -math.inf), math.nextafter(crossing, math.inf)):
            if low < value < high:
                exact = c + (Fraction(value)-a)*(d-c)/(b-a)
                append('map', (value, low, high, start, end), exact)
        position = float(-c/(d-c))
        for t in (position, math.nextafter(position, 0.0), math.nextafter(position, 1.0)):
            if 0.0 < t < 1.0:
                append('lerp', (start, end, t), c+(d-c)*Fraction(t))
    return rows


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--samples', type=int, default=5000)
    args = parser.parse_args()
    if not 1 <= args.samples <= 10000:
        parser.error('--samples must be in [1,10000]')
    data = json.dumps(vectors(args.samples))
    subprocess.run(['php', str(Path(__file__).with_suffix('.php'))], input=data, text=True, check=True)


if __name__ == '__main__':
    main()
