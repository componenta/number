#!/usr/bin/env python3
"""Certify stored exact and bounded divisibility expectations without PHP."""
import argparse
import json
import math
import re
from fractions import Fraction
from pathlib import Path

from verify_binary64_fixtures import decode, equal


def decimal_parts(text):
    if not isinstance(text, str):
        raise ValueError('Expected a decimal string')
    match = re.fullmatch(r'([+-]?)([0-9]*)(?:\.([0-9]*))?(?:[eE]([+-]?[0-9]+))?', text)
    if match is None or not (match[2] + (match[3] or '')):
        raise ValueError(f'Invalid decimal fixture operand: {text!r}')
    fraction = match[3] or ''
    coefficient = int(match[1] + match[2] + fraction)
    exponent = int(match[4] or '0') - len(fraction)
    return coefficient, exponent


def divisible(value, divisor):
    a, ae = decimal_parts(value)
    b, be = decimal_parts(divisor)
    b = abs(b)
    if not b:
        raise ValueError('Zero fixture divisor')
    if not a:
        return True
    shift = ae - be
    if shift >= 0:
        # Modular exponentiation certifies even extremely large decimal
        # shifts, without constructing powers of ten or factoring b.
        return (a % b) * pow(10, shift, b) % b == 0
    quotient, remainder = divmod(abs(a), b)
    if remainder:
        return False
    digits = str(quotient)
    return len(digits) - len(digits.rstrip('0')) >= -shift


def approximate(value, divisor, decimal_divisor):
    if divisible(repr(value), decimal_divisor):
        return True
    if not math.isfinite(divisor) or divisor == 0.0:
        return False
    # An approximate match is permitted only when conversion retains the
    # exact decimal divisor. Compare independently normalized rationals.
    if Fraction(repr(divisor)) != Fraction(decimal_divisor):
        return False
    quotient = abs(Fraction(value) / Fraction(divisor))
    nearest = round(quotient)
    tolerance = min(Fraction(1e-9), Fraction(2)**-49 * max(1, quotient))
    return 0 < quotient <= 2**53 and nearest >= 1 and abs(quotient - nearest) <= tolerance


def rows(data, size):
    if not isinstance(data, list) or not data:
        raise ValueError('Missing divisibility fixture rows')
    for i, row in enumerate(data):
        if not isinstance(row, list) or len(row) != size or not isinstance(row[-1], str) or not row[-1]:
            raise ValueError(f'Invalid divisibility fixture row {i}')
        yield i, row


def verify_limbs(data):
    seen = set()
    for i, (value, divisor, expected, label) in rows(data, 4):
        actual = divisible(value, divisor)
        context = f'limbs/{i}/{label}'
        equal(actual, expected, context)
        if (value, divisor) in seen:
            raise ValueError(f'{context}: duplicate operands')
        seen.add((value, divisor))
        if label.endswith('-missing'):
            equal(actual, False, context + '/missing factor')
    return len(seen)


def verify_tolerance(data):
    seen = set()
    for i, (kind, input_value, value_bits, strict, bounded, label) in rows(data, 6):
        context = f'tolerance/{i}/{label}'
        value = decode(value_bits)
        if kind == 'float':
            divisor = decode(input_value)
            decimal_divisor = repr(divisor)
        elif kind == 'decimal':
            decimal_parts(input_value)
            decimal_divisor = input_value
            divisor = float(input_value)
        else:
            raise ValueError(f'{context}: unknown divisor kind')
        equal(divisible(repr(value), decimal_divisor), strict, context + '/strict')
        equal(approximate(value, divisor, decimal_divisor), bounded, context + '/bounded')
        identity = (kind, input_value, value_bits)
        if identity in seen:
            raise ValueError(f'{context}: duplicate operands')
        seen.add(identity)
    return 2 * len(seen)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--fixtures', type=Path, default=Path(__file__).resolve().parents[1] / 'tests' / 'Fixtures')
    args = parser.parse_args()
    for name, verify in (('divisibility-limbs-oracle', verify_limbs),
                         ('divisibility-tolerance-oracle', verify_tolerance)):
        path = args.fixtures / (name + '.json')
        count = verify(json.loads(path.read_text(encoding='utf-8')))
        print(f'{path.name}: {count} independent fixture expectations verified.')


if __name__ == '__main__':
    main()
