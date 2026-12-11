#!/usr/bin/env python3
"""Check aggregate public contracts using exact rational arithmetic and binary64 bit patterns."""
import argparse
import itertools
from fractions import Fraction
import math
from pathlib import Path
import random
import struct
import subprocess
import sys

from oracle_driver import verify_json_oracle


OPERATIONS = ('sum', 'product', 'average', 'min', 'max')
PREFERRED_OPERATIONS = ('sum-prefer-integer', 'average-prefer-integer')


def encode(value):
    if type(value) is int:
        return ['i', str(value)]
    return ['f', struct.pack('>d', value).hex()]


def expected(method, values, budget, width):
    preferred = method in PREFERRED_OPERATIONS
    low, high = -(1 << (width - 1)), (1 << (width - 1)) - 1
    if preferred:
        method = method.removesuffix('-prefer-integer')
        # Integer preference normalizes the exact represented value, not
        # the decimal spelling or a cast of an out-of-range float.
        values = [int(x) if type(x) is float and x.is_integer()
                  and low <= int(x) <= high else x for x in values]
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
    if preferred and not floating and result.denominator == 1 and low <= result <= high:
        return encode(int(result))
    if preferred or floating or method == 'average':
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



def long_vectors(width, samples):
    """Use long, nonzero products with compensated exponents and late budget errors."""
    rng = random.Random(652023)
    rows = []
    low, high = -(1 << (width - 1)), (1 << (width - 1)) - 1
    tiny = 2.0**-1074
    largest = sys.float_info.max
    pool = [low, high, -1, 0, 1, -0.0, 0.0, tiny, -tiny, largest, -largest]

    def add(values, methods, budget=None):
        encoded = [encode(x) for x in values]
        for method in methods:
            rows.append([method, encoded, budget, expected(method, values, budget, width)])

    for _ in range(samples):
        # Long sums mix exact integers, cancelling magnitudes and subnormals.
        values = [rng.choice([rng.randint(low, high), rng.randint(-7, 7),
                              math.ldexp(rng.uniform(-1.0, 1.0), rng.randint(-1074, 1023)),
                              rng.choice(pool)]) for _ in range(rng.randint(25, 150))]
        add(values, OPERATIONS)
        add(values[::-1], ('sum', 'product', 'average'))
        add(values, ('product',), rng.randint(width, 2048))

        # Keep the product nonzero and choose powers of two to bring it
        # near a desired output magnitude. The exact product may require
        # thousands of bits and would overflow or underflow if rounded
        # after each native multiplication.
        factors = [rng.choice([3, 5, 7, 9, 11, -3, 1.0 + 2.0**-52,
                               1.0 - 2.0**-53, 0.5, 2, high, low])
                   for _ in range(rng.randint(20, 250))]
        exact = abs(math.prod(map(Fraction, factors), start=Fraction(1)))
        order = exact.numerator.bit_length() - exact.denominator.bit_length()
        if exact < Fraction(2)**order:
            order -= 1
        shift = rng.choice([-1076, -1075, -1074, -1022, -1, 0, 1023, 1024,
                            rng.randint(-1075, 1024)]) - order
        while shift:
            part = max(-1000, min(1000, shift))
            factors.append(2.0**part)
            shift -= part
        add(factors, ('product',))
        rng.shuffle(factors)
        add(factors, ('product', 'sum', 'average'))
        add(factors, ('product',), rng.randint(width, 8192))
    return rows


def boundary_vectors(width, samples):
    """Exhaust typed short lists and bracket the exact odd-coefficient width."""
    rng = random.Random(253371)
    rows = []

    def add(values, methods=OPERATIONS, budget=None):
        encoded = [encode(x) for x in values]
        for method in methods:
            rows.append([method, encoded, budget, expected(method, values, budget, width)])

    # Keep equal numeric values of different types and both zero signs as
    # distinct operands: ties preserve the first input's representation.
    pool = [-2, -1, 0, 1, 2, -0.0, 0.0, -1.0, 1.0, -0.5, 0.5]
    for size in range(4):
        for values in itertools.product(pool, repeat=size):
            add(values)

    for _ in range(samples):
        factors = [rng.choice([3, 5, 7, 9, 11, -3, (1 << (width-2))+1,
                               1.0 + 2.0**-52, 1.0 - 2.0**-53, 0.5, 2])
                   for _ in range(rng.randint(2, 30))]
        exact = abs(math.prod(map(Fraction, factors), start=Fraction(1)))
        odd = exact.numerator // (exact.numerator & -exact.numerator)
        bits = odd.bit_length()
        if bits <= width:
            continue
        top = exact.numerator.bit_length() - exact.denominator.bit_length()
        if exact < Fraction(2)**top:
            top -= 1
        # Power-of-two scaling changes the result's range, not the odd
        # coefficient. Compare identical budgets in both factor orders.
        shift = rng.choice([-1076, -1075, -1074, -1022, 0, 1023, 1024]) - top
        while shift:
            part = max(-1000, min(1000, shift))
            factors.append(2.0**part)
            shift -= part
        shuffled = factors.copy()
        rng.shuffle(shuffled)
        for budget in (bits-1, bits, bits+1):
            add(factors, ('product',), budget)
            add(shuffled, ('product',), budget)
        add([*factors, -0.0], ('product',), bits-1)
        add([-0.0, *factors], ('product',), bits-1)
    return rows


def integral_sum_vectors(width, samples, methods=('sum', 'average')):
    """Bracket native casts and exercise exact cancellation before later values."""
    rng = random.Random(37651)
    minimum, maximum = -(1 << (width - 1)), (1 << (width - 1)) - 1
    upper = float(-minimum)
    lower = float(minimum)
    pool = [lower, upper, math.nextafter(lower, -math.inf),
            math.nextafter(lower, math.inf), math.nextafter(upper, 0.0),
            math.nextafter(upper, math.inf), 2*lower, 2*upper,
            minimum, maximum, 0, -0.0, 0.0, -0.25, 0.25, -1.5, 1.5]
    rows = []

    def add(values):
        encoded = [encode(x) for x in values]
        for method in methods:
            rows.append([method, encoded, None, expected(method, values, None, width)])

    for _ in range(samples):
        values = [rng.choice([rng.randint(minimum, maximum), float(rng.randint(minimum, maximum)),
                              float(rng.randint(-10000, 10000)), rng.choice(pool)])
                  for _ in range(rng.randint(1, 25))]
        add(values)
        add(values[::-1])
        # Both integer overflow and fractional promotion may cancel
        # exactly. The next values must not reuse a stale accumulator.
        prefix = rng.choice([[maximum, 1, minimum], [7, 0.125, -7, -0.125],
                             [upper, minimum], [lower, maximum, 1]])
        add(prefix + values)
        add([*values, *prefix])
    return rows


def preferred_vectors(width, samples):
    """Check the integer-preferred sum and mean contract used by adapters."""
    rows = []
    pool = [-2, -1, 0, 1, 2, -0.0, 0.0, -1.0, 1.0, -0.5, 0.5]
    for size in range(4):
        for values in itertools.product(pool, repeat=size):
            encoded = [encode(x) for x in values]
            for method in PREFERRED_OPERATIONS:
                rows.append([method, encoded, None, expected(method, values, None, width)])
    # Keep the random workload bounded independently of the exhaustive
    # short lists, while sharing the same native-width boundary generator.
    rows.extend(integral_sum_vectors(width, min(samples, 500), PREFERRED_OPERATIONS))
    return rows


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--samples', type=int, default=2000)
    parser.add_argument('--long-samples', type=int, default=100)
    parser.add_argument('--boundary-samples', type=int, default=200)
    args = parser.parse_args()
    if not 1 <= args.samples <= 10000:
        parser.error('--samples must be in [1,10000]')
    if not 0 <= args.long_samples <= 2000:
        parser.error('--long-samples must be in [0,2000]')
    if not 0 <= args.boundary_samples <= 2000:
        parser.error('--boundary-samples must be in [0,2000]')
    width = int(subprocess.check_output(['php', '-r', 'echo PHP_INT_SIZE * 8;'], text=True))
    if width not in (32, 64):
        raise RuntimeError(f'Unsupported native integer width: {width}')
    rows = (vectors(width, args.samples) + long_vectors(width, args.long_samples)
            + boundary_vectors(width, args.boundary_samples)
            + integral_sum_vectors(width, args.samples)
            + preferred_vectors(width, args.samples))
    verify_json_oracle(['php', str(Path(__file__).with_suffix('.php'))],
                       rows, 'independent aggregate checks passed.', width=width)


if __name__ == '__main__':
    main()
