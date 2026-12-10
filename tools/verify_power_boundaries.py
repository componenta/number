#!/usr/bin/env python3
"""Check integer powers at binary64 range boundaries, including integral floats."""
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
    if abs(exponent) <= 2048:
        exact = Fraction(base) ** exponent
        try:
            return bits(float(exact))
        except OverflowError:
            return bits(-math.inf if exact < 0 else math.inf)
    return rounded_power(base, exponent)


def vectors(samples, width):
    rng = random.Random(794)
    rows = []
    maximum = sys.float_info.max
    normal = sys.float_info.min

    def append(base, exponent, kind):
        n = exponent if kind == 'int' else int(float(exponent))
        result = expected(base, n)
        value = abs(struct.unpack('>d', bytes.fromhex(result))[0])
        # The public contract promises approximate interior arithmetic.
        # Select targeted boundary results, with headroom inside the
        # conservative native dispatch guard rather than at its edge.
        if value <= 1.5 * normal or value >= maximum * (1 - 4 * sys.float_info.epsilon):
            rows.append([bits(base), str(exponent) if kind == 'int' else bits(float(exponent)), kind, result])

    with localcontext() as context:
        context.prec = 160
        overflow = (Decimal.from_float(maximum) + Decimal(2)**970).ln()
        underflow = (Decimal(2)**-1075).ln()
        transition = Decimal.from_float(normal).ln()
        exponents = list(range(1, 41)) + [63, 99, 127, 255, 511, 1023, 1074, 1075, 2048, 2**31, 2**40, 2**53]
        exponents += [rng.randrange(1, 2**53) for _ in range(samples)]
        for magnitude in exponents:
            for sign in (-1, 1):
                exponent = magnitude * sign
                for boundary in (overflow, underflow, transition):
                    base = float((boundary / exponent).exp())
                    if not base or not math.isfinite(base):
                        continue
                    for value in (math.nextafter(base, 0.0), base, math.nextafter(base, math.inf)):
                        if not value or not math.isfinite(value) or value == 1.0:
                            continue
                        if -(1 << (width-1)) <= exponent < (1 << (width-1)):
                            append(value, exponent, 'int')
                        append(value, exponent, 'float')
                        if exponent % 2:
                            append(-value, exponent, 'float')

    # Exact rational regressions, including ties that a finite ln/exp
    # interval cannot resolve because the true value is the midpoint.
    for base, exponent in ((1.696705536435954e46, -7),
                           (1.0782750471021125e-27, 12),
                           (1.2797789835649093e-25, 13),
                           (1.085726189987556e19, -17),
                           (0.0005385672567220938, 99),
                           (2.0516677727099623e-26, -12),
                           (2.0, -1075), (-2.0, -1075),
                           (0.5, 1075), (-0.5, 1075),
                           (2.0, -1074), (2.0, 1024)):
        for kind in ('int', 'float'):
            append(base, exponent, kind)

    # For these exact represented float exponents the result is far
    # beyond the range, by elementary monotonicity of powers.
    rows.extend([
        [bits(math.nextafter(1.0, 2.0)), bits(-1e300), 'float', '0000000000000000'],
        [bits(math.nextafter(1.0, 0.0)), bits(-1e300), 'float', '7ff0000000000000'],
        [bits(math.nextafter(1.0, 0.0)), bits(1e300), 'float', '0000000000000000'],
    ])
    return rows


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--samples', type=int, default=100)
    args = parser.parse_args()
    if not 1 <= args.samples <= 1000:
        parser.error('--samples must be in [1,1000]')
    width = native_integer_width()
    verify_json_oracle(['php', str(Path(__file__).with_suffix('.php'))],
                       vectors(args.samples, width), 'independent integral power boundary checks passed.', width=width)


if __name__ == '__main__':
    main()
