#!/usr/bin/env python3
"""Certify indexed progression and decimal interval fixtures without PHP."""
import argparse
import json
import re
from fractions import Fraction
from pathlib import Path

from verify_binary64_fixtures import decode, encode, equal, native_operand, require_groups


STATUSES = {'end', 'invalid', 'prefix', 'stagnation'}


def observe_sequence(start, end, step, limit, prefix=False):
    if step == 0 or start < end and step < 0 or start > end and step > 0:
        return [], 'invalid'
    floating = isinstance(start, float)
    terms = []
    previous = None
    for index in range(limit + 1):
        exact = Fraction(start) + index * Fraction(step)
        if floating:
            # The first term preserves its original signed-zero representation.
            term = encode(start) if index == 0 else encode(exact)
            if term == 'overflow':
                return terms, 'end'
            value = decode(term)
            if index and value == previous:
                return terms, 'stagnation'
        else:
            value = int(exact)
            term = str(value)
        if (step > 0 and value > end) or (step < 0 and value < end):
            return terms, 'end'
        terms.append(term)
        if prefix and len(terms) == limit:
            return terms, 'prefix'
        if value == end:
            return terms, 'end'
        previous = value
    return terms, 'too_many'


def verify_sequences(rows, width=None):
    if not isinstance(rows, list) or not rows:
        raise ValueError('Missing sequence fixture rows')
    statuses, seen = set(), set()
    terms = 0
    for index, (start, end, step, expected, status, description) in enumerate(rows):
        label = f'sequence/{width or "float"}/{index}/{description}'
        if (not isinstance(expected, list) or len(expected) > 1000 or status not in STATUSES
                or status == 'prefix' and not expected):
            raise ValueError(f'{label}: malformed sequence observation')
        identity = (start, end, step)
        if identity in seen:
            raise ValueError(f'{label}: duplicate sequence operands')
        seen.add(identity)
        statuses.add(status)
        args = [decode(v) if width is None else native_operand('int', v, width)
                for v in identity]
        actual, ending = observe_sequence(*args, len(expected), status == 'prefix')
        equal(ending, status, label + '/termination')
        equal(actual, expected, label + '/terms')
        terms += len(expected)
    required = STATUSES if width is None else STATUSES - {'stagnation'}
    if statuses != required:
        raise ValueError(f'Missing or unexpected sequence termination categories: {statuses}')
    return len(rows), terms


def decimal_order(text):
    # Compare arbitrary decimal exponents without expanding the represented
    # value. Strip trailing zeros so equal-order coefficients sort directly
    # as strings, including when one coefficient is a prefix of another.
    match = re.fullmatch(r'([+-]?)([0-9]*)(?:\.([0-9]*))?(?:[eE]([+-]?[0-9]+))?', text)
    if match is None or not (match[2] + (match[3] or '')):
        raise ValueError(f'Invalid range fixture decimal: {text!r}')
    fraction = match[3] or ''
    digits = (match[2] + fraction).lstrip('0')
    if not digits:
        return 0, (0, '')
    return (-1 if match[1] == '-' else 1,
            (int(match[4] or '0') - len(fraction) + len(digits), digits.rstrip('0')))


def compare_decimal(left, right):
    ls, lm = left
    rs, rm = right
    if ls != rs:
        return (ls > rs) - (ls < rs)
    return ls * ((lm > rm) - (lm < rm))


def verify_ranges(groups):
    if not isinstance(groups, list) or not groups:
        raise ValueError('Missing range fixture groups')
    checks = 0
    for group, rows in enumerate(groups):
        if not isinstance(rows, list) or not rows:
            raise ValueError(f'Empty range fixture group {group}')
        keys, ranks = [], []
        for kind, value, rank in rows:
            if type(rank) is not int or rank < 0:
                raise ValueError('Invalid range fixture rank')
            if kind == 'float':
                value = repr(decode(value))
            elif kind == 'int':
                native_operand('int', value, 32)
            elif kind != 'string':
                raise ValueError(f'Invalid range scalar kind: {kind}')
            keys.append(decimal_order(value))
            ranks.append(rank)
        for i, left in enumerate(keys):
            for j, right in enumerate(keys):
                expected = (ranks[i] > ranks[j]) - (ranks[i] < ranks[j])
                equal(compare_decimal(left, right), expected, f'range/{group}/{i}/{j}')
                checks += 1
    return checks


def verify(data):
    if not isinstance(data, dict) or set(data) != {'float', 'integer', 'ranges'}:
        raise ValueError('Incomplete interval fixture groups')
    require_groups(data['integer'], {'32', '64'})
    counts = [verify_sequences(data['float'])]
    counts.extend(verify_sequences(rows, int(width)) for width, rows in data['integer'].items())
    return sum(c[0] for c in counts), sum(c[1] for c in counts), verify_ranges(data['ranges'])


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--fixture', type=Path, default=Path(__file__).resolve().parents[1] / 'tests' / 'Fixtures' / 'interval-oracle.json')
    args = parser.parse_args()
    rows, terms, ranks = verify(json.loads(args.fixture.read_text(encoding='utf-8')))
    print(f'{args.fixture.name}: {rows} sequence outcomes, {terms} terms and {ranks} rank comparisons independently verified.')


if __name__ == '__main__':
    main()
