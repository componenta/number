#!/usr/bin/env python3
"""Independent exact-rational square-root oracle for half-integer powers."""
from decimal import Decimal, localcontext
from fractions import Fraction
import math
from pathlib import Path
import struct

from oracle_driver import native_integer_width, verify_json_oracle


def bits(value):
    return struct.pack('>d', value).hex()


def root_bits(value):
    # Scale the exact rational so its square root has at most 53 integer
    # bits. The floor root of floor(n/d) is exactly floor(sqrt(n/d)).
    n, d = value.numerator, value.denominator
    top = n.bit_length() - d.bit_length()
    if (n < d << top if top >= 0 else n << -top < d):
        top -= 1
    exponent = top // 2
    if exponent > 1023:
        return '7ff0000000000000'
    if exponent < -1075:
        return '0000000000000000'
    scale = max(-1074, exponent - 52)
    if scale >= 0:
        d <<= 2 * scale
    else:
        n <<= -2 * scale
    q = math.isqrt(n // d)
    comparison = 4 * n - d * (2 * q + 1)**2
    if comparison > 0 or (comparison == 0 and q % 2):
        q += 1
    return bits(float(q) * 2.0**scale)


def vectors():
    minimum = float.fromhex('0x1p-1022')
    half_max = 2.0**1023
    underflow = Fraction(2)**-1075
    overflow = Fraction(float.fromhex('0x1.fffffffffffffp1023')) + Fraction(2)**970
    rows = []
    with localcontext() as context:
        context.prec = 120
        for p in range(-199, 200, 2):
            for boundary in (underflow, overflow, Fraction(2)**-1022, Fraction(2)**1023):
                # Decimal is only used to select candidates. Every expected
                # result is independently computed from an exact Fraction.
                center = float(((Decimal(boundary.numerator) / Decimal(boundary.denominator)).ln() * 2 / p).exp())
                if not math.isfinite(center) or center <= 0:
                    continue
                for base in (math.nextafter(center, 0), center, math.nextafter(center, math.inf)):
                    if not math.isfinite(base) or base <= 0:
                        continue
                    expected = root_bits(Fraction(base)**p)
                    result = struct.unpack('>d', bytes.fromhex(expected))[0]
                    # This scan selects the range-boundary neighbors.
                    if result > 1.5 * minimum and result < 1.1 * half_max:
                        continue
                    rows.append([bits(base), p / 2, expected])

    # Independently round ordinary non-dyadic reciprocals as well.
    # Both the base and the doubled exponent are exact rationals.
    for base in (0.3125, 0.625, 0.75, 1.125, 1.25, 1.5, 1.75, 2.5, 3.25):
        for p in (-17, -13, -7, -5, -3, -1, 3, 5, 13):
            rows.append([bits(base), p / 2, root_bits(Fraction(base)**p)])
    return rows


def main():
    width = native_integer_width()
    verify_json_oracle(['php', str(Path(__file__).with_suffix('.php'))],
                       vectors(), 'independent half-integer power checks passed.', width=width)


if __name__ == '__main__':
    main()
