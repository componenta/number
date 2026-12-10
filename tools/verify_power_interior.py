#!/usr/bin/env python3
"""Check ordinary and extreme represented powers against directed Decimal intervals."""
import math
from pathlib import Path
import random
import struct

from verify_power import bits, rounded_power

from oracle_driver import native_integer_width, verify_json_oracle


def vectors():
    rng = random.Random(113)
    rows = []
    for i in range(600):
        base = math.ldexp(rng.uniform(1, 2), rng.randrange(-1000, 1001))
        exponent = rng.uniform(-600, 600) / max(1, abs(math.log2(base)))
        if i % 4 == 0:
            base = math.nextafter(1.0, 2.0)
            exponent = rng.uniform(-2**53, 2**53)
        if i % 4 == 1:
            base = math.nextafter(1.0, 0.0)
            exponent = rng.uniform(-2**53, 2**53)
        expected = rounded_power(base, exponent)
        value = struct.unpack('>d', bytes.fromhex(expected))[0]
        if not 0.0 < value < math.inf:
            raise AssertionError('Expected ordinary positive result')
        rows.append([bits(base), bits(exponent), expected])
    for base in (math.nextafter(1.0, 2.0), math.nextafter(1.0, 0.0), 2.0, 0.5):
        for scale in (31, 32, 52, 53, 62, 63, 64, 1000):
            for sign in (-1, 1):
                exponent = sign * 2.0**scale
                rows.append([bits(base), bits(exponent), rounded_power(base, exponent)])
    return rows


def main():
    width = native_integer_width()
    verify_json_oracle(['php', str(Path(__file__).with_suffix('.php'))],
                       vectors(), 'independently rounded ordinary and extreme power checks passed.', width=width)


if __name__ == '__main__':
    main()
