#!/usr/bin/env python3
"""Check historical static test expectations using only Python's exact arithmetic."""

import argparse
import json
from fractions import Fraction
from pathlib import Path


def equal(actual, expected, label):
    if type(actual) is not type(expected) or actual != expected:
        raise ValueError(f"{label}: expected {expected!r}, independently obtained {actual!r}")


def verify_decimal(path):
    data = json.loads(path.read_text())
    for name in ("compare", "multiple", "parity"):
        if not isinstance(data[name], list) or not data[name]:
            raise ValueError(f"{path}: missing {name} rows")
    checks = 0
    for i, (left, right, expected) in enumerate(data["compare"]):
        a, b = Fraction(left), Fraction(right)
        equal((a > b) - (a < b), expected, f"{path}: compare/{i}")
        checks += 1
    for i, (value, divisor, expected) in enumerate(data["multiple"]):
        quotient = Fraction(value) / Fraction(divisor)
        equal(quotient.denominator == 1, expected, f"{path}: multiple/{i}")
        checks += 1
    for i, (value, even, odd) in enumerate(data["parity"]):
        number = Fraction(value)
        equal(number.denominator == 1 and number.numerator % 2 == 0, even, f"{path}: even/{i}")
        equal(number.denominator == 1 and number.numerator % 2 == 1, odd, f"{path}: odd/{i}")
        checks += 2
    print(f"{path.name}: {checks} exact decimal fixture expectations verified.")


def verify_integer(path):
    widths = json.loads(path.read_text())["widths"]
    if set(widths) != {"32", "64"}:
        raise ValueError("Both native integer widths must be covered")
    checks = 0
    for width, rows in widths.items():
        minimum = -(1 << (int(width) - 1))
        maximum = -minimum - 1
        if not rows:
            raise ValueError(f"No integer vectors for {width}-bit PHP")

        def checked(n):
            return str(n) if minimum <= n <= maximum else None

        def saturated(n):
            return str(max(minimum, min(maximum, n)))

        for i, row in enumerate(rows):
            if len(row) != 13:
                raise ValueError(f"Invalid integer fixture shape: {width}/{i}")
            a, b = map(int, row[:2])
            if not (minimum <= a <= maximum and minimum <= b <= maximum):
                raise ValueError(f"Non-native integer fixture: {width}/{i}")
            operations = [a + b, a - b, a * b]
            results = [checked(n) for n in operations] + [saturated(n) for n in operations]
            if b == 0:
                results.extend([None] * 5)
            else:
                q = abs(a) // abs(b)
                if (a < 0) != (b < 0):
                    q = -q
                results.extend([checked(q), checked(a // b), checked(-(-a // b)),
                                str(a - q * b), str(a % abs(b))])
            for j, (actual, expected) in enumerate(zip(results, row[2:], strict=True)):
                equal(actual, expected, f"{path}: {width}/{i}/{j}")
                checks += 1
    print(f"{path.name}: {checks} exact integer fixture expectations verified.")


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--decimal-only", type=Path)
    args = parser.parse_args()
    fixtures = Path(__file__).resolve().parents[1] / "tests" / "Fixtures"
    if args.decimal_only:
        verify_decimal(args.decimal_only)
    else:
        verify_decimal(fixtures / "exact-numeric-vectors.json")
        verify_integer(fixtures / "integer-oracle.json")


if __name__ == "__main__":
    main()
