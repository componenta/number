#!/usr/bin/env python3
"""Independent rational rounding oracle for long, compensated decimal inputs."""
import argparse
from fractions import Fraction
import math
from pathlib import Path
import random
import struct
import sys

from oracle_driver import native_integer_width, verify_json_oracle

# Coefficients are generated locally, not supplied by external callers.
sys.set_int_max_str_digits(0)


def bits(value):
    return struct.pack('>d', value).hex()


def expected(number):
    try:
        value = float(number)
    except OverflowError:
        return 'range'
    return 'range' if number and value == 0.0 else bits(value)


def dyadic_decimal(number):
    denominator = number.denominator
    assert denominator & (denominator - 1) == 0
    places = denominator.bit_length() - 1
    return number.numerator * 5**places, places


def vectors(samples):
    rng = random.Random(84211)
    rows = []
    for length in (1024, 10000, 19997, 19998, 19999, 20000, 20001, 50000):
        for coefficient in (1, 1234567890123456789, -1234567):
            value = expected(Fraction(coefficient))
            rows.append([str(coefficient) + '0'*length + 'e-' + str(length), value])
            absolute = str(abs(coefficient))
            sign = '-' if coefficient < 0 else ''
            rows.append([sign + '0.' + '0'*length + absolute +
                         'e' + str(length + len(absolute)), value])

    neighbors = [0.0, 5e-324, math.nextafter(sys.float_info.min, 0.0),
                 sys.float_info.min, 0.5, 1.0, 2.0,
                 math.nextafter(sys.float_info.max, 0.0), sys.float_info.max]
    neighbors.extend(struct.unpack('>d', rng.randbytes(8))[0] for _ in range(samples))
    for value in neighbors:
        if not math.isfinite(value):
            continue
        lower = abs(value)
        upper = math.nextafter(lower, math.inf)
        # The overflow midpoint lies half a final ULP above the largest
        # finite value; all other adjacent midpoints are exact dyadics.
        midpoint = ((Fraction(lower) + Fraction(upper)) / 2
                    if math.isfinite(upper) else Fraction(lower) + Fraction(2)**970)
        coefficient, places = dyadic_decimal(midpoint)
        for delta in (-1, 0, 1):
            padding = rng.choice((1025, 10000, 20000))
            numerator = coefficient * 10**padding + delta
            denominator = 10**(places + padding)
            rational = Fraction(numerator, denominator)
            text = str(numerator) + 'e-' + str(places + padding)
            rows.append([text, expected(rational)])
            rows.append(['-' + text, expected(-rational)])

    for length in (1025, 20000):
        rows.extend([
            ['0.' + '0'*length + 'e' + '9'*length, '0000000000000000'],
            ['-0.' + '0'*length + 'e-' + '9'*length, '8000000000000000'],
            ['1e' + '9'*length, 'range'],
            ['1e-' + '9'*length, 'range'],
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
                       vectors(args.samples), 'independent long decimal rounding checks passed.', width=width)


if __name__ == '__main__':
    main()
