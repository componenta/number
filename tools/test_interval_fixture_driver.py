"""Check the independent interval fixture verifier against known cases."""
import unittest
from verify_interval_fixtures import (compare_decimal, decimal_order, observe_sequence,
                                      verify_ranges, verify_sequences)


class IntervalFixtureDriverTest(unittest.TestCase):
    def test_exact_indexed_progression_rounds_each_term_once(self):
        self.assertEqual(observe_sequence(0.0, 0.31, 0.1, 4), ([
            '0000000000000000', '3fb999999999999a', '3fc999999999999a',
            '3fd3333333333334'], 'end'))

    def test_preserves_initial_signed_zero_and_detects_stagnation(self):
        self.assertEqual(observe_sequence(-0.0, 0.0, 1.0, 1), (['8000000000000000'], 'end'))
        self.assertEqual(observe_sequence(1.0, 2.0, 2.0**-54, 1), (['3ff0000000000000'], 'stagnation'))

    def test_checks_native_limits_without_overflow(self):
        self.assertEqual(observe_sequence(2147483646, 2147483647, 2, 1), (['2147483646'], 'end'))
        self.assertEqual(observe_sequence(1, 5, -1, 0), ([], 'invalid'))

    def test_distinguishes_prefix_and_truncated_complete_result(self):
        self.assertEqual(observe_sequence(1, 10, 1, 2, True), (['1', '2'], 'prefix'))
        self.assertEqual(observe_sequence(1, 10, 1, 2), (['1', '2', '3'], 'too_many'))
        with self.assertRaisesRegex(ValueError, 'termination'):
            verify_sequences([['1', '10', '1', ['1', '2'], 'end', 'truncated']], 32)

    def test_rejects_wrong_term_or_duplicate_operands(self):
        with self.assertRaisesRegex(ValueError, '/terms'):
            verify_sequences([['1', '2', '1', ['1', '3'], 'end', 'wrong term']], 32)
        row = ['1', '1', '1', ['1'], 'end', 'singleton']
        with self.assertRaisesRegex(ValueError, 'duplicate'):
            verify_sequences([row, row], 32)

    def test_compares_huge_decimal_orders_and_equivalent_spelling(self):
        self.assertEqual(compare_decimal(decimal_order('-1e999999999999999999999'), decimal_order('-2e999999999999999999998')), -1)
        self.assertEqual(compare_decimal(decimal_order('1.20'), decimal_order('12e-1')), 0)
        self.assertEqual(compare_decimal(decimal_order('1.20'), decimal_order('1.20001')), -1)
        self.assertEqual(verify_ranges([[['int', '0', 0], ['float', '8000000000000000', 0], ['string', '1e999999999999999999999', 1]]]), 9)
        with self.assertRaisesRegex(ValueError, 'range/0'):
            verify_ranges([[['int', '0', 1], ['string', '1', 0]]])


if __name__ == '__main__':
    unittest.main()
