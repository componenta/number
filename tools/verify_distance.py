#!/usr/bin/env python3
"""Independent exactly-rounded binary64 Euclidean distance at sensitive limits."""
import argparse
from fractions import Fraction
import math
from pathlib import Path
import random
import struct

from oracle_driver import verify_json_oracle

MAXIMUM = float.fromhex('0x1.fffffffffffffp1023')
UNIT = math.ulp(0.0)
OVERFLOW_SQUARED = (Fraction(MAXIMUM) + Fraction(2)**970)**2


def expected(pairs):
    square = sum((Fraction(b)-Fraction(a))**2 for a,b in pairs)
    if not square:
        return '0000000000000000'
    if square >= OVERFLOW_SQUARED:
        return None
    exponent = square.numerator.bit_length() - square.denominator.bit_length()
    if square < Fraction(2)**exponent:
        exponent -= 1
    scale = max(-1074, exponent//2-52)
    scaled = square / Fraction(2)**(2*scale)
    floor = math.isqrt(scaled.numerator//scaled.denominator)
    midpoint = Fraction((2*floor+1)**2,4)
    if scaled > midpoint or scaled == midpoint and floor % 2:
        floor += 1
    return struct.pack('>d',float(Fraction(floor)*Fraction(2)**scale)).hex()


def vectors(samples):
    rng = random.Random(13)
    rows = []

    def append(pairs):
        rows.append([pairs,expected(pairs)])

    for x in range(-4,5):
        for y in range(-4,5):
            append([[0.,x*UNIT],[0.,y*UNIT]])
            for z in range(-4,5):
                append([[0.,x*UNIT],[0.,y*UNIT],[0.,z*UNIT]])
    for _ in range(samples):
        a,b,c = [rng.random() for _ in range(3)]
        norm = math.hypot(a,b,c)
        a,b,c = a/norm*MAXIMUM,b/norm*MAXIMUM,c/norm*MAXIMUM
        for d in (c,math.nextafter(c,0.),math.nextafter(c,math.inf)):
            if math.isfinite(d):
                append([[0.,a],[0.,b],[0.,d]])
        # Also generate two-dimensional overflow neighbors.
        norm = math.hypot(a/MAXIMUM,b/MAXIMUM)
        x,y = a/MAXIMUM/norm*MAXIMUM,b/MAXIMUM/norm*MAXIMUM
        for adjacent in (y,math.nextafter(y,0.),math.nextafter(y,math.inf)):
            if math.isfinite(adjacent):
                append([[0.,x],[0.,adjacent]])
        scale = 2.**rng.randint(-1074,-1025)
        append([[rng.randint(-10,10)*scale,rng.randint(-10,10)*scale] for _ in range(3)])
        a = rng.random()*MAXIMUM
        append([[-a,MAXIMUM-a],[0.,0.],[0.,0.]])
    # Independent full-domain vectors, including nonzero origins,
    # cancellation in coordinate differences and ordinary interior norms.
    ordinary = random.Random(76421)
    for _ in range(samples * 2):
        for dimensions in (2, 3):
            append([[ordinary.uniform(-100, 100), ordinary.uniform(-100, 100)]
                    for _ in range(dimensions)])
            append([[math.ldexp(ordinary.uniform(-1, 1), ordinary.randint(-1020, 1023)),
                     math.ldexp(ordinary.uniform(-1, 1), ordinary.randint(-1020, 1023))]
                    for _ in range(dimensions)])
    return rows


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--samples',type=int,default=200)
    args = parser.parse_args()
    if not 1 <= args.samples <= 5000:
        parser.error('--samples must be in [1,5000]')
    verify_json_oracle(['php', str(Path(__file__).with_suffix('.php'))],
                       vectors(args.samples), 'independent distance-boundary checks passed.')


if __name__ == '__main__':
    main()
