"""Verify the external evidence boundary for tolerance and native-width oracles."""
import io
import json
import subprocess
import unittest
from contextlib import redirect_stdout
from unittest.mock import patch

import verify_tolerance
from oracle_driver import native_integer_width


class ToleranceDriverTest(unittest.TestCase):
    def run_driver(self, stdout, stderr='', returncode=0):
        def response(command, **kwargs):
            rows = json.loads(kwargs['input'])
            self.assertGreater(len(rows), 0)
            result = subprocess.CompletedProcess(command, returncode, stdout(len(rows)), stderr)
            if kwargs.get('check'):
                result.check_returncode()
            return result

        with patch('sys.argv', ['verify_tolerance.py', '--samples', '1']), \
             patch('subprocess.run', side_effect=response), redirect_stdout(io.StringIO()) as output:
            verify_tolerance.main()
            return output.getvalue()

    @staticmethod
    def summary(count):
        return f'PHP 8.4.28: {count} independent exact tolerance-boundary checks passed.\n'

    def test_requires_output_even_when_process_exits_successfully(self):
        with self.assertRaises(RuntimeError):
            self.run_driver(lambda count: '')

    def test_rejects_incomplete_count(self):
        with self.assertRaisesRegex(RuntimeError, 'Incomplete'):
            self.run_driver(lambda count: self.summary(count - 1))

    def test_rejects_diagnostics_even_with_complete_summary(self):
        with self.assertRaisesRegex(RuntimeError, 'unexpected warning'):
            self.run_driver(self.summary, stderr='unexpected warning')

    def test_rejects_failure_even_with_complete_summary(self):
        with self.assertRaises((RuntimeError, subprocess.CalledProcessError)):
            self.run_driver(self.summary, returncode=1)

    def test_accepts_complete_exact_summary(self):
        self.run_driver(self.summary)


class NativeIntegerWidthTest(unittest.TestCase):
    def probe(self, stdout, stderr='', returncode=0):
        with patch('subprocess.run', return_value=subprocess.CompletedProcess(
                ['php'], returncode, stdout, stderr)):
            return native_integer_width()

    def test_requires_exact_supported_width(self):
        self.assertEqual(self.probe('4'), 32)
        self.assertEqual(self.probe('8'), 64)
        for output in ('', '0', '16', 'garbage', '8\nextra', '4.0'):
            with self.subTest(output=output), self.assertRaises(RuntimeError):
                self.probe(output)

    def test_rejects_diagnostics_and_nonzero_exit(self):
        with self.assertRaises(RuntimeError):
            self.probe('8', stderr='unexpected warning')
        with self.assertRaises(RuntimeError):
            self.probe('8', returncode=1)


if __name__ == '__main__':
    unittest.main()
