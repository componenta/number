#!/usr/bin/env python3
"""Check aggregate public contracts using exact rational arithmetic and binary64 bit patterns."""
import argparse
from fractions import Fraction
import json
import math
from pathlib import Path
import random
import struct
import subprocess
import sys


OPERATIONS = ('sum', 'product', 'average', 'min', 'max')


def encode(value):
    if type(value) is int:
        return ['i', str(value)]
    return ['f', struct.pack('>d', value).hex()]


def expected(method, values, budget, width):
    floating = any(type(x) is float for x in values)
    exact = [Fraction(x) for x in values]
    if method in ('min', 'max'):
        if not values:
            return ['e', 'NumberDomainException']
        select = min if method == 'min' else max
        return encode(values[select(range(len(values)), key=exact.__getitem__)])
    if method == 'average' and not values:
        return ['e', 'NumberDomainException']
    if method == 'product':
        budget = 65536 if budget is None else budget
        if budget < width:
            return ['e', 'NumberDomainException']
        negative = sum(math.copysign(1, x) < 0 for x in values) % 2
        if 0 in exact:
            return encode(math.copysign(0.0, -1 if negative else 1) if floating else 0)
        result = math.prod(exact, start=Fraction(1))
        n = abs(result.numerator)
        odd = n // (n & -n)
        if odd.bit_length() > budget:
            return ['e', 'NumberResourceLimitException' if floating else 'NumberOverflowException']
    else:
        result = sum(exact, Fraction(0))
        if method == 'average':
            result /= len(values)
    if floating or method == 'average':
        try:
            rounded = float(result)
        except OverflowError:
            return ['e', 'NumberOverflowException']
        return encode(rounded) if math.isfinite(rounded) else ['e', 'NumberOverflowException']
    if not -(1 << (width - 1)) <= result < (1 << (width - 1)):
        return ['e', 'NumberOverflowException']
    return encode(int(result))


def vectors(width, samples):
    rng = random.Random(91623)
    low, high = -(1 << (width - 1)), (1 << (width - 1)) - 1
    tiny = math.ldexp(1.0, -1074)
    normal = sys.float_info.min
    largest = sys.float_info.max
    half = math.ldexp(1.0, 970)
    near_one = math.nextafter(1.0, math.inf)
    pool = [low, high, -1, 0, 1, 3, -3, -0.0, 0.0, -tiny, tiny, normal,
            math.nextafter(normal, 0.0), -largest, largest, near_one, 0.5, -0.5,
            float(low), float(high), math.nextafter(float(high), 0.0)]
    if width == 64:
        pool += [2**53 - 1, 2**53 + 1, -2**53 - 1, 2.0**53]
    rows = []

    def add(values, methods=OPERATIONS, budget=None):
        encoded = [encode(x) for x in values]
        for method in methods:
            rows.append([method, encoded, budget, expected(method, values, budget, width)])

    for values in ([], [0], [-0.0], [0.0, -0.0], [-0.0, 0.0], [-0.0, -2],
                   [low, high], [high, 1, -1], [low, -1, 1], [low, -1, -1],
                   [largest, largest], [largest, largest, -largest], [largest, tiny, -largest],
                   [largest, half], [largest, half / 2], [-largest, -half],
                   [1.0, 2.0**-53], [1.0, 2.0**-53, tiny], [near_one, 2.0**-53],
                   [tiny, 0.0], [-tiny, 0.0], [tiny, 0.5], [-tiny, 0.5], [3*tiny, 0.5],
                   [normal, math.nextafter(normal, 0.0)], [normal, 1.0 - 2.0**-53],
                   [largest, 2.0, 0.5], [tiny, 0.5, 2.0], [1e16, 1.0, -1e16],
                   [2.0**1000]*70 + [2.0**-1000]*70, [2.0**-1000]*70 + [2.0**1000]*70):
        add(values)
        if len(values) > 1:
            add(values[::-1])
    boundary = [(1 << (width - 2)) + 1, 3, 0.5]
    for values in (boundary, boundary + [3], boundary + [3, -0.0], [near_one],
                   [3]*width, [3]*width + [0.5], [3]*width + [-0.0], [1]):
        for budget in (width - 1, width, width + 1, 2*width):
            add(values, ('product',), budget)
    for n in (20, 39, 40, 100, 1000):
        add([3]*n + [2.0**-n], ('product',))
    # The actual default, not an explicit argument: these nonzero odd
    # coefficients straddle the inclusive 65536-bit budget by one bit.
    # Scaling by a power of two keeps the mathematical product finite.
    at_limit = [near_one]*1260 + [32769, 2.0**-15]
    over_limit = [near_one]*1260 + [65537, 2.0**-16]
    for values in (at_limit, over_limit, over_limit + [-0.0]):
        add(values, ('product',))
    for _ in range(samples):
        values = []
        for _ in range(rng.randint(1, 12)):
            choice = rng.randrange(4)
            if choice == 0:
                values.append(rng.randint(low, high))
            elif choice == 1:
                bits = (rng.getrandbits(1) << 63) | (rng.randrange(2047) << 52) | rng.getrandbits(52)
                values.append(struct.unpack('>d', bits.to_bytes(8, 'big'))[0])
            elif choice == 2:
                values.append(rng.choice(pool))
            else:
                values.append(math.ldexp(rng.uniform(-1.0, 1.0), rng.randint(-1000, 1000)))
        add(values)
        add(values[::-1], ('sum', 'product', 'average'))
        add(values, ('product',), rng.randint(width, 8*width))
        a, b = rng.choice(pool), rng.choice(pool)
        add([a, b, -a] if a != low else [a, b, high, 1], ('sum', 'average'))
    return rows


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--samples', type=int, default=2000)
    args = parser.parse_args()
    if not 1 <= args.samples <= 10000:
        parser.error('--samples must be in [1,10000]')
    width = int(subprocess.check_output(['php', '-r', 'echo PHP_INT_SIZE * 8;'], text=True))
    if width not in (32, 64):
        raise RuntimeError(f'Unsupported native integer width: {width}')
    rows = vectors(width, args.samples)
    subprocess.run(['php', str(Path(__file__).with_suffix('.php'))],
                   input=json.dumps(rows), text=True, check=True, timeout=180)


if __name__ == '__main__':
    main()
