#!/usr/bin/env python3
"""Certify native power fixtures with Python rationals and exact root intervals."""
import argparse
import json
import math
from fractions import Fraction
from pathlib import Path

from verify_binary64_fixtures import decode, encode, equal, native_operand, require_groups


GROUPS = {'ordinary', 'range', 'huge', 'fractional'}


def checked_power(base, exponent, width):
    if exponent < 0:
        raise ValueError('Expected nonnegative integer exponent')
    if abs(base) > 1 and exponent >= width:
        return ['overflow', None]
    result = base**exponent
    if -(1 << (width - 1)) <= result < 1 << (width - 1):
        return ['int', str(result)]
    return ['overflow', None]


def integral_power(base, exponent):
    if base == 0 and exponent < 0:
        return ['division_by_zero', None]
    if abs(base) > 1 and abs(exponent) > 1075:
        # Integer bases have magnitude at least two. This proves overflow
        # or rounding to zero without expanding a huge power.
        if exponent > 0:
            return ['overflow', None]
        return ['float', '8000000000000000' if base < 0 and exponent % 2 else '0000000000000000']
    result = encode(Fraction(base)**exponent)
    return ['overflow', None] if result == 'overflow' else ['float', result]


def certify_fractional(base, exponent, expected, label):
    # The fixture domain uses square and fourth roots of integer powers.
    # Compare exact powers of rounding midpoints instead of reproducing
    # the generator's search for the result or using an approximate pow.
    if exponent.denominator not in (2, 4) or abs(exponent.numerator) > 3:
        raise ValueError(f'{label}: unsupported fractional fixture exponent')
    if base < 0:
        equal(['domain', None], expected, label)
        return
    if base == 0:
        equal(['division_by_zero', None] if exponent < 0 else ['float', '0000000000000000'], expected, label)
        return
    if not isinstance(expected, list) or len(expected) != 2 or expected[0] != 'float':
        raise ValueError(f'{label}: expected a finite positive fractional power')
    root = decode(expected[1])
    if root <= 0:
        raise ValueError(f'{label}: expected a positive root')
    target = Fraction(base)**exponent.numerator
    degree = exponent.denominator
    center = Fraction(root)
    lower = (Fraction(math.nextafter(root, 0.0)) + center) / 2
    upper = (Fraction(math.nextafter(root, math.inf)) + center) / 2
    lo, hi = lower**degree, upper**degree
    even = int(expected[1], 16) % 2 == 0
    if not (lo < target < hi or even and target in (lo, hi)):
        raise ValueError(f'{label}: fractional fixture outside nearest-even interval')


def verify(data):
    if not isinstance(data, dict) or set(data) != {'32', '64'}:
        raise ValueError('Expected both native widths')
    checks = 0
    for width_text, groups in data.items():
        width = int(width_text)
        require_groups(groups, GROUPS)
        seen = set()
        for group, rows in groups.items():
            for i, (base_text, exponent_text, kind, expected, expected_float) in enumerate(rows):
                label = f'power/{width}/{group}/{i}'
                base = native_operand('int', base_text, width)
                if kind == 'int':
                    exponent = Fraction(native_operand('int', exponent_text, width))
                elif kind == 'float' and isinstance(exponent_text, str):
                    exponent = Fraction(float(exponent_text))
                else:
                    raise ValueError(f'{label}: invalid exponent kind')
                key = (base, exponent_text, kind)
                if key in seen:
                    raise ValueError(f'{label}: duplicate operands')
                seen.add(key)
                if (group == 'fractional') != (exponent.denominator != 1):
                    raise ValueError(f'{label}: misplaced fractional exponent')
                float_base = int(float(base))
                if exponent.denominator != 1:
                    certify_fractional(base, exponent, expected, label + '/Number')
                    certify_fractional(float_base, exponent, expected_float, label + '/FloatMath')
                else:
                    n = exponent.numerator
                    actual = checked_power(base, n, width) if kind == 'int' and n >= 0 else integral_power(base, n)
                    equal(actual, expected, label + '/Number')
                    equal(integral_power(float_base, n), expected_float, label + '/FloatMath')
                checks += 2
    return checks


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--fixture', type=Path, default=Path(__file__).resolve().parents[1] / 'tests' / 'Fixtures' / 'native-power-oracle.json')
    path = parser.parse_args().fixture
    print(f'{path.name}: {verify(json.loads(path.read_text(encoding="utf-8")))} independent power expectations verified.')


if __name__ == '__main__':
    main()
