#!/usr/bin/env python3
"""Certify positive-base fractional powers near the binary64 range boundaries."""
import argparse
from decimal import Decimal, localcontext
from fractions import Fraction
import math
from pathlib import Path
import random
import struct
import sys

from verify_power import bits, rounded_power

from oracle_driver import native_integer_width, verify_json_oracle


def expected(base, exponent):
    # Exact powers of two also resolve exact halfway cases, for which
    # an ln/exp interval can straddle a rounding midpoint indefinitely.
    mantissa, scale = math.frexp(base)
    if mantissa == 0.5:
        binary_exponent = Fraction(exponent) * (scale - 1)
        if binary_exponent.denominator == 1:
            power = binary_exponent.numerator
            return bits(math.inf if power > 1023 else 0.0 if power <= -1075 else 2.0**power)
    # Decimal(float) represents the exact binary64 exponent. The
    # independent directed transcendental bounds must agree or fail.
    return rounded_power(base, exponent)


def vectors(samples):
    rng = random.Random(61741)
    rows = []
    with localcontext() as context:
        context.prec = 130
        exponents = [i / 4 for i in range(-159, 160, 2)]
        exponents += [(-1 if rng.randrange(2) else 1) * rng.uniform(1.01, 300)
                      for _ in range(samples)]
        boundaries = [(Decimal(2)**-1075).ln(),
                      (Decimal.from_float(sys.float_info.max) + Decimal(2)**970).ln(),
                      (Decimal(2)**-1022).ln()]
        for exponent in exponents:
            if exponent == math.floor(exponent) or 2*exponent == math.floor(2*exponent):
                continue
            for boundary in boundaries:
                center = float((boundary / Decimal.from_float(exponent)).exp())
                if not 0 < center < math.inf:
                    continue
                for base in (math.nextafter(center, 0), center, math.nextafter(center, math.inf)):
                    if not 0 < base < math.inf or base == 1:
                        continue
                    result = expected(base, exponent)
                    value = struct.unpack('>d', bytes.fromhex(result))[0]
                    # Avoid imposing correct rounding on ordinary paths.
                    if value <= 1.5 * sys.float_info.min or value >= 0.55 * sys.float_info.max:
                        rows.append([bits(base), bits(exponent), result])
    return rows


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--samples', type=int, default=100)
    args = parser.parse_args()
    if not 1 <= args.samples <= 400:
        parser.error('--samples must be in [1,400]')
    width = native_integer_width()
    verify_json_oracle(['php', str(Path(__file__).with_suffix('.php'))],
                       vectors(args.samples), 'independently certified fractional power boundary checks passed.', width=width)


if __name__ == '__main__':
    main()
