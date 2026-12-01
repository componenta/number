#!/usr/bin/env python3
"""Measure public divisibility at the default budget or on trusted unlimited input."""
import argparse
import json
from pathlib import Path
import subprocess
import sys

if hasattr(sys, "set_int_max_str_digits"):
    sys.set_int_max_str_digits(0)

parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument("--exponent", type=int, default=30000)
parser.add_argument("--default-budget", action="store_true", help="Exercise the full default 4096-byte budget")
args = parser.parse_args()
if not 1 <= args.exponent <= 100000:
    parser.error("--exponent must be in [1,100000]")

rows = []
if args.default_budget:
    for factor in (2, 5):
        lo, hi = 0, 20000
        while lo < hi:
            center = (lo + hi + 1) // 2
            if len(str(17 * factor ** center)) <= 4096:
                lo = center
            else:
                hi = center - 1
        divisor = str(17 * factor ** lo)
        if len(divisor) != 4096:
            raise RuntimeError("Expected the full default string budget")
        rows.extend([
            [f"full budget: 17*{factor}^{lo}, compensated exponent", divisor, f"17e{lo}", True, "default"],
            [f"full budget: 17*{factor}^{lo}, missing factor", divisor, f"17e{lo-1}", False, "default"],
            [f"oversized original divisor ({factor})", "0" + divisor, "0", "resource_limit", "default"],
        ])
    # Dense 4096-digit dividend and 2048-digit divisor, with a large
    # quotient. Python integers establish both exact and adjacent cases.
    divisor = int("9" * 2048) - 2
    numerator = divisor * int("8" * 2048)
    if len(str(numerator)) != 4096 or numerator % divisor != 0:
        raise RuntimeError("Unexpected dense division benchmark vector")
    rows.extend([
        ["full budget: dense exact division", str(divisor), str(numerator), True, "default"],
        ["full budget: dense nondivisible neighbor", str(divisor), str(numerator + 1), False, "default"],
        ["oversized original candidate", str(divisor), "0" + str(numerator), "resource_limit", "default"],
    ])
else:
    for factor, exponent in [(2, args.exponent), (5, max(1, args.exponent // 2))]:
        divisor = 17 * factor ** exponent
        rows.extend([
            [f"same scale, 17*{factor}^{exponent}", str(divisor), str(3*divisor), True],
            [f"positive shift, 17*{factor}^{exponent}", str(divisor), f"17e{exponent}", True],
            [f"missing factor, 17*{factor}^{exponent}", str(divisor), f"17e{exponent-1}", False],
        ])

subprocess.run(
    ["php", str(Path(__file__).with_suffix(".php"))],
    input=json.dumps(rows), text=True, check=True, timeout=180,
)
