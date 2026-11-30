#!/usr/bin/env python3
"""Measure the public Divisor on explicitly trusted long decimal inputs."""
import argparse
import json
from pathlib import Path
import subprocess
import sys

if hasattr(sys, "set_int_max_str_digits"):
    sys.set_int_max_str_digits(0)

parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument("--exponent", type=int, default=30000)
args = parser.parse_args()
if not 1 <= args.exponent <= 100000:
    parser.error("--exponent must be in [1,100000]")

rows = []
for factor, exponent in [(2, args.exponent), (5, max(1, args.exponent // 2))]:
    divisor = 17 * factor ** exponent
    rows.extend([
        [f"same scale, 17*{factor}^{exponent}", str(divisor), str(3*divisor), True],
        [f"positive shift, 17*{factor}^{exponent}", str(divisor), f"17e{exponent}", True],
        [f"missing factor, 17*{factor}^{exponent}", str(divisor), f"17e{exponent-1}", False],
    ])

subprocess.run(
    ["php", str(Path(__file__).with_suffix(".php"))],
    input=json.dumps(rows), text=True, check=True,
)
