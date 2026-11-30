#!/usr/bin/env python3
"""Compare public float text against CPython's independent shortest decimal.

Decimal equality permits different spellings of the same shortest value.
The sign of zero and the binary64 round trip must also be exact.
"""
import argparse
from decimal import Decimal
import math
from pathlib import Path
import random
import struct
import subprocess


def value(bits):
    return struct.unpack('>d', bits.to_bytes(8, 'big'))[0]


def encoding(number):
    return int.from_bytes(struct.pack('>d', number), 'big')


def vectors(samples):
    rng = random.Random(891743)
    selected = set()

    def add(bits):
        if 0 <= bits < 2**64 and math.isfinite(value(bits)):
            selected.add(bits)

    def neighbors(center):
        for sign in (0, 1 << 63):
            for offset in range(-4, 5):
                add(sign + center + offset)

    # Every normal binade boundary and the decimal decade boundaries,
    # including both signs, subnormals and values adjacent to overflow.
    for exponent in range(1, 2047):
        neighbors(exponent << 52)
    for exponent in range(-323, 309):
        neighbors(encoding(float('1e' + str(exponent))))
    for center in (0, 1, 2, 3, 0x000fffffffffffff, 0x7fefffffffffffff):
        neighbors(center)
    for _ in range(samples):
        add(rng.getrandbits(64))
    return sorted(selected)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--samples', type=int, default=10000)
    args = parser.parse_args()
    if not 1 <= args.samples <= 200000:
        parser.error('--samples must be in [1,200000]')
    rows = vectors(args.samples)
    driver = Path(__file__).with_suffix('.php')
    result = subprocess.run(['php', str(driver)], text=True, capture_output=True,
                            input=''.join(f'{bits:016x}\n' for bits in rows),
                            timeout=120, check=True)
    if result.stderr:
        raise RuntimeError(f'Unexpected PHP diagnostics: {result.stderr[:1000]}')
    lines = result.stdout.splitlines()
    if len(lines) != len(rows):
        raise AssertionError('Incomplete shortest-decimal oracle response')
    checks = 0
    for bits, line in zip(rows, lines, strict=True):
        fields = line.split('\t')
        if len(fields) != 4 or fields[0] != f'{bits:016x}':
            raise AssertionError('Unexpected shortest-decimal oracle response')
        expected = Decimal(repr(value(bits)))
        for precision, text in zip(('-1', '3', '17'), fields[1:], strict=True):
            actual = Decimal(text)
            if (actual != expected or actual.is_signed() != expected.is_signed()
                    or encoding(float(text)) != bits):
                raise AssertionError(f'{bits:016x} precision={precision}: '
                                     f'expected {expected}, got {text}')
            checks += 1
    print(f'{checks} independent shortest-decimal checks passed ({len(rows)} binary64 inputs).')


if __name__ == '__main__':
    main()
