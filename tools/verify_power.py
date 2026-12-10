#!/usr/bin/env python3
"""Independently bound integer powers of represented binary64 operands."""
import argparse
from decimal import Decimal, localcontext, ROUND_FLOOR, ROUND_CEILING
import math
from pathlib import Path
import random
import struct
import sys

from oracle_driver import native_integer_width, verify_json_oracle


def bits(value):
    return struct.pack('>d', value).hex()


def rounded_power(base, exponent):
    # Decimal.ln/exp are correctly rounded. Adjacent Decimal numbers bound
    # each exact transcendental result; multiply with directed rounding.
    for precision in (110, 180, 360):
        with localcontext() as context:
            context.prec = precision
            logarithm = Decimal.from_float(abs(base)).ln()
            low, high = logarithm.next_minus(), logarithm.next_plus()
            if exponent < 0:
                low, high = high, low
            context.rounding = ROUND_FLOOR
            low *= Decimal(exponent)
            context.rounding = ROUND_CEILING
            high *= Decimal(exponent)

            def bound(value, upward):
                if value > 750:
                    return math.inf
                if value < -760:
                    return 0.0
                result = value.exp()
                return float(result.next_plus() if upward else result.next_minus())

            lower, upper = bound(low, False), bound(high, True)
            if bits(lower) == bits(upper):
                return bits(-lower if base < 0 and exponent % 2 else lower)
    raise AssertionError(f'Oracle did not resolve {base!r} ** {exponent}')


def vectors(samples):
    rng = random.Random(91405)
    cases = []
    with localcontext() as context:
        context.prec = 160
        overflow = (Decimal.from_float(sys.float_info.max) + Decimal(2)**970).ln()
        underflow = (Decimal(2)**-1075).ln()
        for i in range(1, 25):
            for direction in (-1, 1):
                base = 1.0
                for _ in range(i):
                    base = math.nextafter(base, 0.0 if direction < 0 else 2.0)
                logarithm = Decimal.from_float(base).ln()
                for boundary in (overflow, underflow):
                    exponent = int(boundary / logarithm)
                    if not -(1 << 63) + 2000 < exponent < (1 << 63) - 2000:
                        continue
                    for offset in range(-4, 5):
                        for sign in (-1, 1):
                            cases.append((sign * base, exponent + offset))
    for _ in range(samples):
        offset = rng.randrange(-2000, 2001) or 1
        base = 1 + offset * 2.0**(-53 if offset < 0 else -52)
        exponent = rng.randrange(-(1 << 63), 1 << 63)
        if abs(exponent) <= 2**53:
            continue
        cases.append((base if rng.randrange(2) else -base, exponent))
    for base in (0.5, 2.0, -2.0, sys.float_info.min, sys.float_info.max,
                 5e-324, -5e-324, math.nextafter(1.0, 0.0),
                 math.nextafter(1.0, 2.0), -math.nextafter(1.0, 2.0)):
        for exponent in (-2**63, -2**63+1, -2**53-1, 2**53+1, 2**63-1):
            cases.append((base, exponent))
    return [[base, str(exponent), rounded_power(base, exponent)]
            for base, exponent in cases]


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--samples', type=int, default=1000)
    args = parser.parse_args()
    if not 1 <= args.samples <= 10000:
        parser.error('--samples must be in [1,10000]')
    width = native_integer_width()
    if width == 32:
        print('Large native integer exponents require 64-bit PHP; 32-bit exponent range is exact in binary64.')
        return
    verify_json_oracle(['php', str(Path(__file__).with_suffix('.php'))],
                       vectors(args.samples), 'independently bounded large integer power checks passed.')


if __name__ == '__main__':
    main()
