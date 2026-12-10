#!/usr/bin/env python3
"""Independently certify existing binary64 and mixed arithmetic test fixtures."""
import argparse
import json
import math
import re
import struct
from fractions import Fraction
from pathlib import Path


OPERATIONS = {'add', 'subtract', 'multiply', 'divide', 'remainder'}
MODES = {'HalfAwayFromZero', 'HalfTowardsZero', 'HalfEven', 'HalfOdd',
         'TowardsZero', 'AwayFromZero', 'NegativeInfinity', 'PositiveInfinity'}


def decode(bits):
    if not isinstance(bits, str) or re.fullmatch(r'[0-9a-f]{16}', bits) is None:
        raise ValueError(f'Invalid binary64 encoding: {bits!r}')
    value = struct.unpack('>d', bytes.fromhex(bits))[0]
    if not math.isfinite(value):
        raise ValueError(f'Nonfinite fixture operand: {bits}')
    return value


def sign(value):
    return math.copysign(1.0, value) < 0 if isinstance(value, float) else value < 0


def encode(value, negative_zero=False):
    try:
        result = float(value)
    except OverflowError:
        return 'overflow'
    if not math.isfinite(result):
        return 'overflow'
    if not value and negative_zero:
        result = -0.0
    return struct.pack('>d', result).hex()


def arithmetic(operation, left, right):
    a, b = Fraction(left), Fraction(right)
    sa, sb = sign(left), sign(right)
    if operation in ('divide', 'remainder') and not b:
        return 'division_by_zero'
    if operation == 'add':
        return encode(a + b, not a and not b and sa and sb)
    if operation == 'subtract':
        return encode(a - b, not a and not b and sa and not sb)
    if operation == 'multiply':
        return encode(a * b, sa != sb)
    if operation == 'divide':
        return encode(a / b, sa != sb)
    if operation == 'remainder':
        return encode(a - int(a / b) * b, sa)
    raise ValueError(f'Unknown arithmetic operation: {operation}')


def decimal_round(bits, precision, mode):
    if type(precision) is not int or not -1000 <= precision <= 1000 or mode not in MODES:
        raise ValueError('Unsupported rounding fixture precision or mode')
    value = decode(bits)
    # Python's shortest round-trip decimal spelling is independent of PHP.
    step = Fraction(10) ** -precision
    magnitude = abs(Fraction(repr(value))) / step
    whole, remainder = divmod(magnitude.numerator, magnitude.denominator)
    tie = 2 * remainder - magnitude.denominator
    negative = sign(value)
    increment = {
        'HalfAwayFromZero': tie >= 0,
        'HalfTowardsZero': tie > 0,
        'HalfEven': tie > 0 or tie == 0 and whole % 2 == 1,
        'HalfOdd': tie > 0 or tie == 0 and whole % 2 == 0,
        'TowardsZero': False,
        'AwayFromZero': remainder != 0,
        'NegativeInfinity': negative and remainder != 0,
        'PositiveInfinity': not negative and remainder != 0,
    }[mode]
    rounded = (whole + increment) * step
    result = encode(-rounded if negative else rounded, negative)
    return None if result == 'overflow' else result


def equal(actual, expected, label):
    if type(actual) is not type(expected) or actual != expected:
        raise ValueError(f'{label}: fixture {expected!r}, independent result {actual!r}')


def require_groups(data, groups):
    if not isinstance(data, dict) or set(data) != groups:
        raise ValueError(f'Expected fixture groups {sorted(groups)}')
    if any(not isinstance(rows, list) or not rows for rows in data.values()):
        raise ValueError('Empty or invalid fixture group')


def certify_square_root(bits, expected, label):
    value, root = decode(bits), decode(expected)
    if value == 0.0:
        equal(expected, bits, label)
        return
    if value < 0 or root <= 0:
        raise ValueError(f'{label}: invalid real square root')
    # A correctly rounded positive root lies in its nearest-even interval.
    # Certify both endpoints by squaring exact rational midpoints, without
    # calling either PHP's square-root implementation or a native sqrt.
    target, center = Fraction(value), Fraction(root)
    lower = (Fraction(math.nextafter(root, 0.0)) + center) / 2
    upper = (Fraction(math.nextafter(root, math.inf)) + center) / 2
    even = int(expected, 16) % 2 == 0
    if not (lower * lower < target < upper * upper or
            even and target in (lower * lower, upper * upper)):
        raise ValueError(f'{label}: square-root fixture outside nearest-even interval')


def verify_basic(data):
    require_groups(data, {'arithmetic', 'parity', 'squareRoot'})
    if {row[0] for row in data['arithmetic']} != OPERATIONS:
        raise ValueError('Incomplete binary64 arithmetic operations')
    for i, (operation, a, b, expected) in enumerate(data['arithmetic']):
        equal(arithmetic(operation, decode(a), decode(b)), expected, f'arithmetic/{i}')
    for i, (bits, expected) in enumerate(data['parity']):
        n = Fraction(decode(bits))
        equal(n.numerator % 2 if n.denominator == 1 else None, expected, f'parity/{i}')
    for i, (bits, expected) in enumerate(data['squareRoot']):
        certify_square_root(bits, expected, f'squareRoot/{i}')
    return sum(map(len, data.values()))


def native_operand(kind, value, width):
    if kind == 'float':
        return decode(value)
    if kind != 'int' or not isinstance(value, str) or re.fullmatch(r'-?(0|[1-9][0-9]*)', value) is None:
        raise ValueError('Invalid native fixture operand')
    number = int(value)
    if not -(1 << (width - 1)) <= number < 1 << (width - 1):
        raise ValueError('Out-of-range native integer fixture')
    return number


def verify_mixed(data):
    widths = data['widths']
    require_groups(widths, {'32', '64'})
    for width, rows in widths.items():
        if {row[0] for row in rows} != OPERATIONS:
            raise ValueError(f'Incomplete mixed arithmetic operations for {width}')
        for i, (operation, ak, a, bk, b, expected) in enumerate(rows):
            if ak == bk == 'int' and operation != 'divide':
                raise ValueError('Expected mixed or floating-result division fixture')
            actual = arithmetic(operation, native_operand(ak, a, int(width)),
                                native_operand(bk, b, int(width)))
            equal(actual, expected, f'mixed/{width}/{i}')
    return sum(map(len, widths.values()))


def verify_rounding(data):
    require_groups(data, {'ties', 'boundaries', 'random'})
    for group, rows in data.items():
        if {row[2] for row in rows} != MODES:
            raise ValueError(f'Incomplete rounding modes: {group}')
        for i, (bits, precision, mode, expected) in enumerate(rows):
            equal(decimal_round(bits, precision, mode), expected, f'rounding/{group}/{i}')
    return sum(map(len, data.values()))


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--fixtures', type=Path, default=Path(__file__).resolve().parents[1] / 'tests' / 'Fixtures')
    args = parser.parse_args()
    for name, verify in (('binary64-basic-oracle', verify_basic),
                         ('mixed-arithmetic-oracle', verify_mixed),
                         ('float-rounding-oracle', verify_rounding)):
        path = args.fixtures / (name + '.json')
        count = verify(json.loads(path.read_text(encoding='utf-8')))
        print(f'{path.name}: {count} independent fixture expectations verified.')


if __name__ == '__main__':
    main()
