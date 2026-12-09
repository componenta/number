"""Check that the percentage oracle requires complete external PHP evidence."""
import io
import json
import subprocess
import unittest
from contextlib import redirect_stdout
from unittest.mock import patch

import verify_percentage_boundaries as oracle


class PercentageBoundaryDriverTest(unittest.TestCase):
    def run_driver(self, stdout, stderr='', returncode=0):
        with patch('sys.argv', ['verify_percentage_boundaries.py', '--samples', '1']), \
             patch.object(oracle.subprocess, 'run') as run, redirect_stdout(io.StringIO()) as output:
            def response(command, **kwargs):
                rows = json.loads(kwargs['input'])
                self.assertGreater(len(rows), 0)
                return subprocess.CompletedProcess(command, returncode, stdout(len(rows)), stderr)
            run.side_effect = response
            oracle.main()
            return output.getvalue()

    @staticmethod
    def summary(count):
        return f'PHP 8.4.28: {count} independent percentage-boundary checks passed.\n'

    def test_rejects_nonzero_process_even_with_success_summary(self):
        with self.assertRaisesRegex(RuntimeError, 'exit=1'):
            self.run_driver(self.summary, returncode=1)

    def test_rejects_incomplete_count(self):
        with self.assertRaisesRegex(RuntimeError, 'Incomplete'):
            self.run_driver(lambda count: self.summary(count - 1))

    def test_rejects_diagnostics_even_with_success_summary(self):
        with self.assertRaisesRegex(RuntimeError, 'numerical mismatch'):
            self.run_driver(self.summary, stderr='numerical mismatch')

    def test_accepts_complete_exact_summary(self):
        self.assertRegex(self.run_driver(self.summary), r'^PHP 8\.4\.28: [1-9][0-9]* independent percentage-boundary checks passed\.\n$')

    def test_rejects_successful_process_without_verification_output(self):
        with self.assertRaises(RuntimeError):
            self.run_driver(lambda count: '')


if __name__ == '__main__':
    unittest.main()
