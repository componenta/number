#!/usr/bin/env python3
"""Check historical static test expectations using only Python's exact arithmetic."""

import argparse
import json
import math
import struct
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



def native_widths(path):
    data = json.loads(path.read_text())
    if set(data) != {"32", "64"}:
        raise ValueError(f"{path}: expected both native widths")
    for width, groups in data.items():
        minimum = -(1 << (int(width) - 1))
        yield width, minimum, -minimum - 1, groups


def rows_for(groups, name):
    rows = groups[name]
    if not isinstance(rows, list) or not rows:
        raise ValueError(f"Missing fixture group: {name}")
    return rows


def binary64(bits):
    if not isinstance(bits, str) or len(bits) != 16:
        raise ValueError(f"Invalid binary64 encoding: {bits!r}")
    value = struct.unpack(">d", bytes.fromhex(bits))[0]
    if not math.isfinite(value):
        raise ValueError(f"Nonfinite binary64 fixture: {bits}")
    return value


def checked_integer(value, minimum, maximum):
    return str(value) if minimum <= value <= maximum else None


def radix_value(text, radix, canonical=False):
    if type(radix) is not int or not 2 <= radix <= 36:
        raise ValueError(f"Invalid fixture radix: {radix!r}")
    digits = text[1:] if text.startswith(("+", "-")) else text
    alphabet = "0123456789abcdefghijklmnopqrstuvwxyz"[:radix]
    if not digits or any(d not in alphabet for d in digits.lower()) or not digits.isascii():
        raise ValueError(f"Invalid radix fixture: {text!r} in base {radix}")
    value = int(text, radix)
    if canonical and (text.startswith("+") or text != text.lower()
                      or (digits.startswith("0") and text != "0")):
        raise ValueError(f"Noncanonical radix fixture: {text!r}")
    return value


def verify_native_contracts(path):
    checks = 0
    for width, minimum, maximum, groups in native_widths(path):
        for i, (radix, target, number, canonical, alternate, converted, expected) in enumerate(
                rows_for(groups, "radix")):
            label = f"{path}: {width}/radix/{i}"
            value = int(number)
            equal(radix_value(canonical, radix, True), value, label + "/canonical")
            equal(radix_value(alternate, radix), value, label + "/alternate")
            equal(radix_value(converted, target, True), value, label + "/converted")
            equal(checked_integer(value, minimum, maximum), expected, label + "/range")
            checks += 4
        for i, (a, b, gcd, lcm) in enumerate(rows_for(groups, "arithmetic")):
            label = f"{path}: {width}/arithmetic/{i}"
            a, b = int(a), int(b)
            if not (minimum <= a <= maximum and minimum <= b <= maximum):
                raise ValueError(f"{label}: out-of-range operands")
            equal(checked_integer(math.gcd(a, b), minimum, maximum), gcd, label + "/gcd")
            equal(checked_integer(math.lcm(a, b), minimum, maximum), lcm, label + "/lcm")
            checks += 2
        for i, (base, exponent, expected) in enumerate(rows_for(groups, "powers")):
            label = f"{path}: {width}/powers/{i}"
            base = int(base)
            if not minimum <= base <= maximum or type(exponent) is not int or exponent < 0:
                raise ValueError(f"{label}: invalid power operands")
            equal(checked_integer(pow(base, exponent), minimum, maximum), expected, label)
            checks += 1
        for i, (index, factorial, fibonacci) in enumerate(rows_for(groups, "sequences")):
            label = f"{path}: {width}/sequences/{i}"
            if type(index) is not int or index < 0:
                raise ValueError(f"{label}: invalid sequence index")
            a, b = 0, 1
            for _ in range(index):
                a, b = b, a + b
            equal(checked_integer(math.factorial(index), minimum, maximum),
                  factorial, label + "/factorial")
            equal(checked_integer(a, minimum, maximum), fibonacci, label + "/fibonacci")
            checks += 2
    print(f"{path.name}: {checks} exact radix and arithmetic fixture expectations verified.")


def exact_percentage(count_text, rate, maximum):
    count = int(count_text)
    if not 0 <= count <= maximum or not 0 <= rate <= 100:
        raise ValueError("Invalid percentage fixture operands")
    return str(count * rate // 100)


def verify_native_boundaries(path):
    checks = 0
    for width, minimum, maximum, groups in native_widths(path):
        for i, (integer, bits, expected) in enumerate(rows_for(groups, "comparison")):
            label = f"{path}: {width}/comparison/{i}"
            a = int(integer)
            if not minimum <= a <= maximum:
                raise ValueError(f"{label}: out-of-range integer")
            b = Fraction.from_float(binary64(bits))
            equal((a > b) - (a < b), expected, label)
            checks += 1
        for i, (count, rate, expected) in enumerate(rows_for(groups, "percentage")):
            label = f"{path}: {width}/percentage/{i}"
            # The input is a decimal spelling of a binary64 percentage.
            # Certify its shortest decimal before using exact arithmetic.
            shortest = Fraction(repr(float(rate)))
            equal(shortest, Fraction(rate), label + "/shortest decimal")
            equal(exact_percentage(count, shortest, maximum), expected, label + "/floor")
            checks += 2
    print(f"{path.name}: {checks} native boundary fixture expectations verified.")


def verify_percentage_floor(path):
    checks = 0
    required = {"decimal", "boundary", "limits", "scientific", "nativeProducts"}
    for width, minimum, maximum, groups in native_widths(path):
        if set(groups) != required:
            raise ValueError(f"{path}: incomplete percentage groups for {width}")
        for group in sorted(required):
            for i, (count, bits, expected) in enumerate(rows_for(groups, group)):
                # Python's independently implemented shortest round-trip
                # decimal is the contract, not the exact binary fraction.
                rate = Fraction(repr(binary64(bits)))
                equal(exact_percentage(count, rate, maximum), expected,
                      f"{path}: {width}/{group}/{i}")
                checks += 1
    print(f"{path.name}: {checks} exact percentage fixture expectations verified.")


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
        verify_native_contracts(fixtures / "native-contract-oracle.json")
        verify_native_boundaries(fixtures / "native-boundary-oracle.json")
        verify_percentage_floor(fixtures / "percentage-floor-oracle.json")

        # The Filter compatibility job uses this script alone in decimal-only mode.
        from verify_decimal_representation_fixtures import verify_file
        verify_file(fixtures / "decimal-representation-oracle.json")


if __name__ == "__main__":
    main()
