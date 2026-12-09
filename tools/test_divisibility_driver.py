"""Protect the divisibility oracle against invalid external observations."""
import io
import json
import math
import subprocess
import unittest
from contextlib import redirect_stdout
from fractions import Fraction
from unittest.mock import patch

import verify_divisibility as oracle


class DivisibilityDriverTest(unittest.TestCase):
    def run_driver(self, replace_first=None, stderr='', truncate=False):
        # Use the real deterministic input generator. Only the external PHP
        # process is replaced, with complete, independently computed rows.
        def response(command, **kwargs):
            rows = json.loads(kwargs['input'])
            self.assertEqual(rows[0], [3.0, 3.0])
            observed = []
            for divisor, value in rows:
                d, v = repr(divisor), repr(value)
                strict = (Fraction(v) % Fraction(d)) == 0
                q = abs(Fraction(value) / Fraction(divisor))
                n = math.floor(q + Fraction(1, 2))
                approximate = strict or (
                    0 < q <= 2**53 and n > 0
                    and abs(q-n) <= Fraction(1e-9)
                    and abs(q-n) <= max(1, q) / 2**49
                )
                observed.append([strict, approximate, d, v])
            if replace_first is not None:
                observed[0] = replace_first
            if truncate:
                observed.pop()
            stdout = ''.join(json.dumps(row) + '\n' for row in observed)
            return subprocess.CompletedProcess(command, 0, stdout, stderr)

        with patch('sys.argv', ['verify_divisibility.py', '--samples', '1']), \
             patch('subprocess.run', side_effect=response), redirect_stdout(io.StringIO()) as output:
            oracle.main()
            return output.getvalue()

    def test_accepts_valid_independent_results(self):
        self.assertIn('independent exact and bounded divisibility checks passed.', self.run_driver())

    def test_rejects_false_result_disguised_by_changed_decimal_observation(self):
        # 3 / 3 is exactly one, regardless of what the external process
        # claims the input decimal representation was. Old code accepts it.
        with self.assertRaises(AssertionError):
            self.run_driver([False, True, '3.0', '4.0'])

    def test_rejects_numeric_values_instead_of_boolean_predicates(self):
        with self.assertRaises(AssertionError):
            self.run_driver([1, 1, '3.0', '3.0'])

    def test_rejects_non_string_decimal_observations(self):
        with self.assertRaises(AssertionError):
            self.run_driver([True, True, 3, 3])

    def test_rejects_diagnostics_even_when_results_match(self):
        with self.assertRaises(RuntimeError):
            self.run_driver(stderr='unexpected warning')

    def test_rejects_incomplete_response(self):
        with self.assertRaises((ValueError, AssertionError, RuntimeError)):
            self.run_driver(truncate=True)


if __name__ == '__main__':
    unittest.main()
