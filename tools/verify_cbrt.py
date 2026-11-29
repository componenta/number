#!/usr/bin/env python3
"""Independent binary64 cube-root accuracy oracle using exact rational arithmetic."""
import argparse
from fractions import Fraction
import json
import math
from pathlib import Path
import random
import struct
import subprocess


def rounded_root(value):
    number = Fraction(abs(value))
    exponent = number.numerator.bit_length() - number.denominator.bit_length()
    if number < Fraction(2)**exponent:
        exponent -= 1
    scale = exponent//3-52
    scaled = number/Fraction(2)**(3*scale)
    integer = scaled.numerator//scaled.denominator

    low, high = 0, 1 << 53
    while high-low > 1:
        middle = (low+high)//2
        if middle**3 <= integer:
            low = middle
        else:
            high = middle
    midpoint = Fraction((2*low+1)**3,8)
    if scaled > midpoint or scaled == midpoint and low % 2:
        low += 1
    root = float(Fraction(low)*Fraction(2)**scale)
    return -root if value < 0 else root


def vectors(samples):
    rng = random.Random(221)
    values = []
    for exponent in range(-1074,1024):
        value = 2.**exponent
        values.extend((value, math.nextafter(value,math.inf), math.nextafter(value,0.)))
    for _ in range(samples):
        value = struct.unpack('>d',rng.randbytes(8))[0]
        if math.isfinite(value) and value:
            values.append(value)
    rows = []
    for index,value in enumerate(values):
        if not value or not math.isfinite(value):
            continue
        if index % 2:
            value = -value
        exact = rounded_root(value)
        lower = math.nextafter(math.nextafter(exact,-math.inf),-math.inf)
        upper = math.nextafter(math.nextafter(exact,math.inf),math.inf)
        rows.append([value,lower,upper])
    return rows


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--samples',type=int,default=1000)
    args = parser.parse_args()
    if not 1 <= args.samples <= 10000:
        parser.error('--samples must be in [1,10000]')
    subprocess.run(['php',str(Path(__file__).with_suffix('.php'))],
                   input=json.dumps(vectors(args.samples)),text=True,check=True)


if __name__ == '__main__':
    main()
