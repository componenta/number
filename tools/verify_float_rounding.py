#!/usr/bin/env python3
"""Independent canonical-decimal float rounding oracle (Python stdlib only)."""

import argparse
import decimal
import math
from pathlib import Path
import random
import struct

from oracle_driver import verify_json_oracle


MODES = {
    "HalfAwayFromZero": decimal.ROUND_HALF_UP,
    "HalfTowardsZero": decimal.ROUND_HALF_DOWN,
    "HalfEven": decimal.ROUND_HALF_EVEN,
    "HalfOdd": None,
    "TowardsZero": decimal.ROUND_DOWN,
    "AwayFromZero": decimal.ROUND_UP,
    "NegativeInfinity": decimal.ROUND_FLOOR,
    "PositiveInfinity": decimal.ROUND_CEILING,
}


def vectors(samples):
    randomizer = random.Random(20261129)
    modes = list(MODES)
    rows = []
    with decimal.localcontext() as context:
        context.prec = 1000
        for index in range(samples):
            value = struct.unpack(">d", randomizer.randbytes(8))[0]
            if not math.isfinite(value) or value == 0.0:
                continue
            text = repr(value)
            number = decimal.Decimal(text)
            precision = (
                randomizer.randint(-350, 350)
                if index % 4 == 0
                else -number.adjusted() + randomizer.randint(-4, 20)
            )
            mode = modes[index % len(modes)]
            step = decimal.Decimal(1).scaleb(-precision)
            if mode == "HalfOdd":
                coefficient = number / step
                truncated = coefficient.to_integral_value(rounding=decimal.ROUND_DOWN)
                if abs(coefficient - truncated) == decimal.Decimal("0.5"):
                    rounded = (
                        truncated if truncated % 2
                        else truncated + (-1 if coefficient < 0 else 1)
                    ) * step
                else:
                    rounded = number.quantize(step, rounding=decimal.ROUND_HALF_EVEN)
            else:
                rounded = number.quantize(step, rounding=MODES[mode])
            result = float(rounded)
            expected = struct.pack(">d", result).hex() if math.isfinite(result) else None
            rows.append([text, precision, mode, expected])
    return rows


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--samples", type=int, default=16000)
    args = parser.parse_args()
    if not 1 <= args.samples <= 100000:
        parser.error("--samples must be in [1,100000]")
    rows = vectors(args.samples)
    runner = Path(__file__).with_suffix(".php")
    for options in (
        [],
        ["-d", "serialize_precision=3"],
        ["-d", "disable_functions=ini_get,ini_set"],
    ):
        verify_json_oracle(["php", *options, str(runner)], rows,
                           'independent decimal float-rounding checks passed.')


if __name__ == "__main__":
    main()
