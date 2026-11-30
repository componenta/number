#!/usr/bin/env python3
"""Certify powers immediately on both sides of binary64 midpoints near one."""
import argparse
from decimal import Decimal, localcontext
import json
import math
from pathlib import Path
import sys

from verify_power import bits, rounded_power

FIXTURE = Path(__file__).resolve().parents[1] / 'tests/Fixtures/power-near-one-oracle.json'


def vectors():
    rows = []
    bases = [float.fromhex('0x0.0000000000001p-1022'), sys.float_info.max,
             math.nextafter(1.0, 0.0), math.nextafter(1.0, 2.0), 0.5, 2.0]
    with localcontext() as context:
        context.prec = 180
        # The spacing below one is half the spacing above it.
        midpoints = [Decimal(1) - Decimal(k) * Decimal(2) ** -54 for k in (1, 3)]
        midpoints += [Decimal(1) + Decimal(k) * Decimal(2) ** -53 for k in (1, 3)]
        for base in bases:
            logarithm = Decimal.from_float(base).ln()
            for midpoint in midpoints:
                # The center only selects inputs. Each expected output is
                # independently certified with outward Decimal bounds over
                # the exact represented base and exponent.
                center = float(midpoint.ln() / logarithm)
                for exponent in (math.nextafter(center, -math.inf), center,
                                 math.nextafter(center, math.inf)):
                    rows.append([bits(base), bits(exponent), rounded_power(base, exponent)])
    return rows


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    generated = json.dumps(vectors(), separators=(',', ':')) + '\n'
    if args.check:
        if FIXTURE.read_text(encoding='utf-8') != generated:
            raise AssertionError('Near-one power fixture differs from independent oracle')
    else:
        FIXTURE.write_text(generated, encoding='utf-8')
    print(f'{len(vectors())} certified near-one power vectors.')


if __name__ == '__main__':
    main()
