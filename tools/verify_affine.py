#!/usr/bin/env python3
"""Verify binary64 affine cancellation and underflow boundaries against exact rational arithmetic."""
import argparse
from fractions import Fraction
import math
from pathlib import Path
import random
import struct

from oracle_driver import verify_json_oracle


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

    # Cover the full ordinary domain, not just results that trigger a
    # cancellation or subnormal recovery path. Use an exact rational oracle.
    ordinary = random.Random(137209)
    for _ in range(samples):
        a = math.ldexp(ordinary.uniform(-1, 1), ordinary.randint(-1020, 1023))
        b = math.ldexp(ordinary.uniform(-1, 1), ordinary.randint(-1020, 1023))
        t = ordinary.random()
        if 0 < t < 1 and a != b:
            append('lerp', (a, b, t), Fraction(a) + (Fraction(b)-Fraction(a))*Fraction(t))
        lo, x, hi = sorted(math.ldexp(ordinary.uniform(-1, 1), ordinary.randint(-1020, 1023)) for _ in range(3))
        if lo < x < hi and a != b and (lo, hi) != (a, b):
            append('map', (x, lo, hi, a, b), Fraction(a) + (Fraction(b)-Fraction(a))*(Fraction(x)-Fraction(lo))/(Fraction(hi)-Fraction(lo)))

    # Independently solve for the normal/subnormal rounding midpoint.
    # A rounded native result may already be normal even when the exact
    # rational result should round to the largest subnormal.
    boundary_rng = random.Random(872)
    normal = 2.0 ** -1022
    unit = 2.0 ** -1074
    midpoint = Fraction(normal) - Fraction(unit) / 2
    for _ in range(samples):
        target = boundary_rng.uniform(.5, 2)
        source = boundary_rng.uniform(.5, 2)
        centered_value = float(midpoint * Fraction(source) / Fraction(target))
        low = -boundary_rng.uniform(.1, .5) * normal
        high = boundary_rng.uniform(1.1, 1.9) * normal
        position = float((midpoint - Fraction(low)) / (Fraction(high) - Fraction(low)))
        width = boundary_rng.uniform(1, 2)
        mapped_value = float(Fraction(position) * Fraction(width))
        for sign in (-1.0, 1.0):
            for value in (centered_value, math.nextafter(centered_value, 0.0),
                          math.nextafter(centered_value, math.inf)):
                append('map', (value, -source, source, -sign*target, sign*target),
                       Fraction(sign) * Fraction(value) * Fraction(target) / Fraction(source))
            for t in (position, math.nextafter(position, 0.0), math.nextafter(position, 1.0)):
                a, b = map(Fraction, (sign*low, sign*high))
                append('lerp', (sign*low, sign*high, t), a+(b-a)*Fraction(t))
            for value in (mapped_value, math.nextafter(mapped_value, 0.0),
                          math.nextafter(mapped_value, math.inf)):
                a, b = map(Fraction, (sign*low, sign*high))
                append('map', (value, 0.0, width, sign*low, sign*high),
                       a+(b-a)*Fraction(value)/Fraction(width))
    return rows


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--samples', type=int, default=5000)
    args = parser.parse_args()
    if not 1 <= args.samples <= 10000:
        parser.error('--samples must be in [1,10000]')
    verify_json_oracle(['php', str(Path(__file__).with_suffix('.php'))],
                       vectors(args.samples), 'independent affine cancellation checks passed.')


if __name__ == '__main__':
    main()
