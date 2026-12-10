"""Verify fixture validation against known divisibility cases."""
import unittest
from verify_divisibility_fixtures import (approximate, divisible, verify_limbs,
                                          verify_tolerance)


class DivisibilityFixtureDriverTest(unittest.TestCase):
    def test_large_exponents_do_not_need_expansion(self):
        exponent = '9' * 120
        self.assertTrue(divisible('2e' + exponent, '128'))
        self.assertFalse(divisible('2e' + exponent, '7'))
        self.assertFalse(divisible('1e-' + exponent, '1'))
        self.assertTrue(divisible('21e-' + exponent, '7e-' + exponent))

    def test_exact_decimal_divisibility_and_zero(self):
        self.assertTrue(divisible('-0.375', '0.125'))
        self.assertFalse(divisible('0.376', '0.125'))
        self.assertTrue(divisible('300e-3', '3e-1'))
        self.assertFalse(divisible('301e-3', '3e-1'))
        self.assertTrue(divisible('-0e99999', '1e-99999'))
        with self.assertRaisesRegex(ValueError, 'Zero fixture divisor'):
            divisible('0', '0')

    def test_rejects_mislabeled_missing_factor_and_duplicates(self):
        row = ['17e1', '34e0', True, 'factor-2-1-missing']
        with self.assertRaisesRegex(ValueError, 'missing factor'):
            verify_limbs([row])
        row = ['17e0', '34e0', False, 'factor-2-1-missing']
        self.assertEqual(verify_limbs([row]), 1)
        with self.assertRaisesRegex(ValueError, 'duplicate operands'):
            verify_limbs([row, row])

    def test_rejects_incorrect_boolean_and_empty_fixture(self):
        with self.assertRaisesRegex(ValueError, 'fixture'):
            verify_limbs([['2', '1', 1, 'integer']])
        with self.assertRaisesRegex(ValueError, 'Missing'):
            verify_limbs([])

    def test_exact_matches_override_native_conversion_limit(self):
        self.assertTrue(approximate(1.0, 0.0, '1e-10000'))
        self.assertFalse(approximate(1.0, 0.0, '3e-10000'))
        self.assertFalse(approximate(0.3, 0.1, '0.10000000000000001'))

    def test_bounded_relative_and_absolute_tolerance(self):
        self.assertTrue(approximate(0.30000000000000004, 0.1, '0.1'))
        self.assertFalse(approximate(0.3000000000001, 0.1, '0.1'))
        self.assertFalse(approximate(1e-16, 1.0, '1'))
        self.assertTrue(approximate(1048576.000000001, 1.0, '1'))
        self.assertFalse(approximate(1048576.0000000012, 1.0, '1'))

    def test_rejects_wrong_tolerance_expectation_and_duplicate_rows(self):
        row = ['float', '3ff0000000000000', '3fefffffffffffff', False, True, 'relative boundary']
        self.assertEqual(verify_tolerance([row]), 2)
        with self.assertRaisesRegex(ValueError, '/bounded'):
            verify_tolerance([[*row[:4], False, row[-1]]])
        with self.assertRaisesRegex(ValueError, 'duplicate operands'):
            verify_tolerance([row, row])


if __name__ == '__main__':
    unittest.main()
