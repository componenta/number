#!/usr/bin/env python3
"""Check ordinary pow error against directed high-precision Decimal intervals."""
import json
import math
from pathlib import Path
import random
import struct
import subprocess

from verify_power import bits, rounded_power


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
        # A two-ULP target is checked on the selected deterministic sample,
        # not asserted as a universal bound for all native libm variants.
        lower, upper = value, value
        for _ in range(2):
            lower = math.nextafter(lower, -math.inf)
            upper = math.nextafter(upper, math.inf)
        rows.append([bits(base), bits(exponent), expected, bits(lower), bits(upper)])
    return rows


if __name__ == '__main__':
    subprocess.run(['php', str(Path(__file__).with_suffix('.php'))],
                   input=json.dumps(vectors()), text=True, check=True)
