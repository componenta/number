#!/usr/bin/env python3
"""Certify decimal representation fixtures without PHP or the JS generator."""
import argparse
import json
from pathlib import Path

from verify_divisibility_fixtures import decimal_parts


FIELDS = {'input', 'equivalent', 'nextValue', 'orderToNext', 'sign',
          'coefficient', 'order', 'scales', 'parity', 'integer', 'plain'}


def signed_integer(value):
    return [(value > 0) - (value < 0), str(abs(value))]


def representation(text):
    coefficient, scale = decimal_parts(text.strip(' \t\n\r\v\f'))
    sign = (coefficient > 0) - (coefficient < 0)
    if not sign:
        return 0, '0', 0, 0, 1
    raw = str(abs(coefficient))
    digits = raw.rstrip('0')
    order = scale + len(raw)
    return sign, digits, order, order - len(digits), len(raw)


def compare(left, right):
    ls, ld, lo, _, _ = left
    rs, rd, ro, _, _ = right
    if ls != rs:
        return (ls > rs) - (ls < rs)
    # Equal-order canonical significands can be compared lexically: a
    # proper prefix is smaller because the remaining digits cannot all be zero.
    a, b = (lo, ld), (ro, rd)
    return ls * ((a > b) - (a < b))


def integer_result(sign, digits, order, scale, width):
    if scale < 0:
        return ['invalid', None]
    if order > len(str(1 << (width - 1))):
        return ['overflow', None]
    value = sign * int(digits) * 10**scale
    if not -(1 << (width - 1)) <= value < 1 << (width - 1):
        return ['overflow', None]
    return ['value', str(value)]


def equal(actual, expected, label):
    # JSON comparison preserves types recursively (True is not the integer 1).
    if json.dumps(actual, sort_keys=True) != json.dumps(expected, sort_keys=True):
        raise ValueError(f'{label}: fixture {expected!r}, independent result {actual!r}')


def verify(data):
    if not isinstance(data, list) or not data:
        raise ValueError('Missing decimal representation fixture rows')
    seen = set()
    checks = 0
    for index, row in enumerate(data):
        label = f'decimal representation/{index}'
        if not isinstance(row, dict) or set(row) != FIELDS:
            raise ValueError(f'{label}: invalid fixture fields')
        text = row['input']
        if not isinstance(text, str) or text in seen:
            raise ValueError(f'{label}: invalid or duplicate input')
        seen.add(text)
        parsed = representation(text)
        sign, digits, order, scale, raw_length = parsed
        expectations = {
            'sign': sign,
            'coefficient': digits,
            'order': signed_integer(order),
            'scales': {str(length): signed_integer(order - length if sign else 0)
                       for length in range(len(digits), raw_length + 1)},
            'parity': None if scale < 0 else 0 if scale > 0 else int(digits[-1]) % 2,
            'plain': not any(c in text for c in '.eE'),
            'orderToNext': compare(parsed, representation(row['nextValue'])),
        }
        for field, expected in expectations.items():
            equal(expected, row[field], f'{label}/{field}')
            checks += 1
        equal(compare(parsed, representation(row['equivalent'])), 0, label + '/equivalent')
        checks += 1
        if set(row['integer']) != {'32', '64'}:
            raise ValueError(f'{label}: missing native width')
        for width in (32, 64):
            equal(integer_result(sign, digits, order, scale, width), row['integer'][str(width)],
                  f'{label}/integer/{width}')
            checks += 1
    return checks


def verify_file(path):
    count = verify(json.loads(path.read_text(encoding='utf-8')))
    print(f'{path.name}: {count} independent fixture expectations verified.')
    return count


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--fixture', type=Path, default=Path(__file__).resolve().parents[1] / 'tests' / 'Fixtures' / 'decimal-representation-oracle.json')
    verify_file(parser.parse_args().fixture)


if __name__ == '__main__':
    main()
