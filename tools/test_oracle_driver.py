"""Regression tests for the evidence boundary of independent numerical oracles."""
import io
import json
import subprocess
import sys
import unittest
from contextlib import redirect_stdout
from unittest.mock import patch

import verify_affine
from oracle_driver import verify_json_oracle


class OracleDriverTest(unittest.TestCase):
    def run_affine(self, stdout, stderr='', returncode=0):
        with patch('sys.argv', ['verify_affine.py', '--samples', '1']), \
             patch('subprocess.run') as run, redirect_stdout(io.StringIO()) as output:
            def response(command, **kwargs):
                rows = json.loads(kwargs['input'])
                self.assertGreater(len(rows), 0)
                return subprocess.CompletedProcess(command, returncode, stdout(len(rows)), stderr)
            run.side_effect = response
            verify_affine.main()
            return output.getvalue()

    @staticmethod
    def summary(count):
        return f'PHP 8.4.28: {count} independent affine cancellation checks passed.\n'

    def test_rejects_successful_process_without_verification_output(self):
        with self.assertRaises(RuntimeError):
            self.run_affine(lambda count: '')

    def test_rejects_incomplete_count(self):
        with self.assertRaisesRegex(RuntimeError, 'Incomplete'):
            self.run_affine(lambda count: self.summary(count - 1))

    def test_rejects_extra_output(self):
        with self.assertRaisesRegex(RuntimeError, 'Incomplete'):
            self.run_affine(lambda count: self.summary(count) + 'unexpected output\n')

    def test_rejects_diagnostics_even_with_success_summary(self):
        with self.assertRaisesRegex(RuntimeError, 'numerical mismatch'):
            self.run_affine(self.summary, stderr='numerical mismatch')

    def test_rejects_nonzero_process_even_with_success_summary(self):
        with self.assertRaisesRegex(RuntimeError, 'exit=1'):
            self.run_affine(self.summary, returncode=1)

    def test_accepts_complete_exact_summary(self):
        self.assertRegex(self.run_affine(self.summary),
                         r'^PHP 8\.4\.28: [1-9][0-9]* independent affine cancellation checks passed\.\n$')


    def test_requires_matching_native_integer_width(self):
        command = [sys.executable, '-c',
                   "import json,sys; print(f'PHP 8.4.28 (32-bit): {len(json.load(sys.stdin))} independent aggregate checks passed.')"]
        with redirect_stdout(io.StringIO()) as output:
            verify_json_oracle(command, [[1]], 'independent aggregate checks passed.', width=32)
        self.assertEqual(output.getvalue(), 'PHP 8.4.28 (32-bit): 1 independent aggregate checks passed.\n')
        with self.assertRaisesRegex(RuntimeError, 'Incomplete'):
            verify_json_oracle(command, [[1]], 'independent aggregate checks passed.', width=64)

    def test_rejects_empty_generated_population(self):
        with self.assertRaisesRegex(RuntimeError, 'No numerical oracle cases'):
            verify_json_oracle([sys.executable, '-c', 'raise SystemExit(1)'], [], 'checks passed.')

    def test_does_not_accept_timed_out_verifier(self):
        command = [sys.executable, '-c', 'pass']
        with patch('subprocess.run', side_effect=subprocess.TimeoutExpired(command, 180)):
            with self.assertRaises(subprocess.TimeoutExpired):
                verify_json_oracle(command, [[1]], 'checks passed.')


if __name__ == '__main__':
    unittest.main()
