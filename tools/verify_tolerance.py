#!/usr/bin/env python3
"""Independent exact rational tolerance-boundary oracle over binary64 inputs."""
import argparse
from fractions import Fraction
import math
from pathlib import Path
import random
import struct

from oracle_driver import verify_json_oracle


def vectors(samples):
    rng = random.Random(261129)
    rows = []

    def append(a, b, absolute, relative):
        a, b, absolute, relative = map(float, (a, b, absolute, relative))
        difference = abs(Fraction(a) - Fraction(b))
        scale = max(abs(Fraction(a)), abs(Fraction(b)))
        expected = difference <= max(Fraction(absolute), scale * Fraction(relative))
        rows.append([repr(a), repr(b), repr(absolute), repr(relative), expected])

    def neighbors(value):
        return sorted({value, math.nextafter(value, 0.0), math.nextafter(value, math.inf)})

    for a, b in [(1., -5e-324), (1., -1e-20), (1., 1e-20), (-1., 5e-324),
                 (1.7976931348623157e308, -1.), (5e-324, 0.), (5e-324, 1e-323),
                 (1., 0.), (0., 0.), (1., 1.), (1., -1.)]:
        for absolute in [0., 1., 5e-324, 1.7976931348623157e308]:
            for relative in [0., .5, .6, 1.]:
                append(a, b, absolute, relative)

    for _ in range(samples):
        a = struct.unpack('>d', rng.randbytes(8))[0]
        b = struct.unpack('>d', rng.randbytes(8))[0]
        if not math.isfinite(a) or not math.isfinite(b):
            continue
        difference = abs(Fraction(a) - Fraction(b))
        scale = max(abs(Fraction(a)), abs(Fraction(b)))
        try:
            absolute = float(difference)
        except OverflowError:
            absolute = math.inf
        if math.isfinite(absolute):
            for tolerance in neighbors(absolute):
                if math.isfinite(tolerance) and tolerance >= 0:
                    append(a, b, tolerance, 0.)
        if scale:
            relative = float(difference / scale)
            for tolerance in neighbors(relative):
                if 0 <= tolerance <= 1:
                    append(a, b, 0., tolerance)

    return rows


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--samples', type=int, default=4000)
    args = parser.parse_args()
    if not 1 <= args.samples <= 10000:
        parser.error('--samples must be in [1,10000]')
    verify_json_oracle(['php', str(Path(__file__).with_suffix('.php'))],
                       vectors(args.samples), 'independent exact tolerance-boundary checks passed.')


if __name__ == '__main__':
    main()
