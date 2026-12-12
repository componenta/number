"""Regression tests for the independent aggregate fault classifier."""
import json
from pathlib import Path
from subprocess import CompletedProcess
import tempfile
import unittest

from verify_aggregate_mutations import (
    CAST_SITE, DIAGNOSTIC, MARKER, TARGET, classify_fault, fault_cases,
    require_baseline, require_fault_anchors,
)


class AggregateMutationDiagnosticTest(unittest.TestCase):
    def setUp(self):
        directory = tempfile.TemporaryDirectory()
        self.addCleanup(directory.cleanup)
        self.source = Path(directory.name) / 'fault.php'
        self.source.write_text('<?php\n' + CAST_SITE + '\n', encoding='utf-8')
        self.label = 'included exclusive native upper bound'
        self.row = ['sum', [], None, ['f', '3ff0000000000000']]
        # The actual diagnostic observed on PHP 8.5.13 (64-bit).
        self.warning = [0, 'sum', 2, str(self.source.resolve()), 2,
                        'The float 9.223372036854776E+18 is not representable as an int, cast occurred']

    @staticmethod
    def process(code, marker, payload, stdout=''):
        return CompletedProcess([], code, stdout, marker + json.dumps(payload) + '\n')

    def test_numeric_mismatch_and_expected_cast_warning_have_distinct_categories(self):
        numerical = self.process(1, MARKER, [0, 'sum', ['f', 'c3f0000000000000'], self.row[3]])
        diagnostic = self.process(2, DIAGNOSTIC, self.warning)
        self.assertEqual(classify_fault(numerical, self.label, self.row, self.source)[0], 'numerical mismatch')
        self.assertEqual(classify_fault(diagnostic, self.label, self.row, self.source)[0], 'out-of-range cast warning')
        self.assertEqual(classify_fault(diagnostic, 'accepted float below native minimum', self.row, self.source)[0],
                         'out-of-range cast warning')

    def test_only_the_expected_diagnostic_at_the_mutated_cast_site_is_accepted(self):
        variants = ((0, 1), (1, 'product'), (2, 512), (3, '/unexpected/file.php'),
                    (4, 1), (4, 0), (4, True), (5, 'Unexpected warning'),
                    (5, 'The float NAN is not representable as an int, cast occurred'))
        for index, value in variants:
            with self.subTest(index=index, value=value):
                payload = self.warning.copy()
                payload[index] = value
                with self.assertRaises(RuntimeError):
                    classify_fault(self.process(2, DIAGNOSTIC, payload), self.label, self.row, self.source)
        warning = self.process(2, DIAGNOSTIC, self.warning)
        with self.assertRaises(RuntimeError):
            classify_fault(warning, 'lost final native batch', self.row, self.source)
        for code in (0, 1, 255):
            with self.subTest(code=code), self.assertRaises(RuntimeError):
                classify_fault(self.process(code, DIAGNOSTIC, self.warning), self.label, self.row, self.source)
        self.source.write_text('<?php\ntrigger_error("unexpected");\n', encoding='utf-8')
        with self.assertRaises(RuntimeError):
            classify_fault(warning, self.label, self.row, self.source)

    def test_rejects_malformed_or_unrelated_numerical_evidence(self):
        for payload in ([1, 'sum', ['i', '0'], self.row[3]],
                        [0, 'product', ['i', '0'], self.row[3]],
                        [0, 'sum', self.row[3], self.row[3]],
                        [0, 'sum', ['i', '0'], ['i', '1']],
                        [0, 'sum', None, self.row[3]]):
            with self.subTest(payload=payload), self.assertRaises(RuntimeError):
                classify_fault(self.process(1, MARKER, payload), self.label, self.row, self.source)
        valid = [0, 'sum', ['i', '0'], self.row[3]]
        for result in (self.process(0, MARKER, valid), self.process(255, MARKER, valid),
                       self.process(1, MARKER, valid, stdout='unexpected output'),
                       CompletedProcess([], 1, '', 'PHP Fatal error\n')):
            with self.subTest(result=result), self.assertRaises(RuntimeError):
                classify_fault(result, self.label, self.row, self.source)

    def test_fault_anchors_match_checked_out_source_on_both_native_widths(self):
        original = TARGET.read_text(encoding='utf-8')
        for width in (32, 64):
            with self.subTest(width=width):
                require_fault_anchors(original, fault_cases(width))

    def test_fault_anchor_preflight_rejects_stale_ambiguous_and_noop_mutations(self):
        for original, before, after in (
            ('different', 'old', 'new'),
            ('old old', 'old', 'new'),
            ('old', 'old', 'old'),
        ):
            with self.subTest(original=original, before=before, after=after):
                with self.assertRaisesRegex(RuntimeError, 'Stale or ambiguous aggregate fault: probe'):
                    require_fault_anchors(original, [('probe', before, after)])
        require_fault_anchors('old', [('probe', 'old', 'new')])

    def test_baseline_requires_complete_success_without_diagnostics(self):
        output = 'PHP 8.5.13 (64-bit): 15 independent aggregate checks passed.\n'
        require_baseline(CompletedProcess([], 0, output, ''), 64, 15)
        for result in (CompletedProcess([], 0, '', ''), CompletedProcess([], 1, output, ''),
                       CompletedProcess([], 0, output, 'warning'),
                       CompletedProcess([], 0, output.replace('15', '14'), ''),
                       CompletedProcess([], 0, output.replace('64-bit', '32-bit'), '')):
            with self.subTest(result=result), self.assertRaises(RuntimeError):
                require_baseline(result, 64, 15)


if __name__ == '__main__':
    unittest.main()
