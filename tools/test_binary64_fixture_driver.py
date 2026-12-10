"""Regression checks for the independent fixture evidence, not Number's implementation."""
import unittest
from fractions import Fraction

from verify_binary64_fixtures import (arithmetic, certify_square_root, decimal_round,
                                      encode, equal, native_operand, verify_basic)


class Binary64FixtureDriverTest(unittest.TestCase):
    def test_exact_native_mixed_arithmetic(self):
        self.assertEqual(arithmetic('subtract', 9007199254740993, 9007199254740992.0),
                         '3ff0000000000000')
        self.assertEqual(arithmetic('divide', 1, -0.0), 'division_by_zero')
        self.assertEqual(arithmetic('remainder', -6, 3.0), '8000000000000000')

    def test_nearest_even_underflow_and_overflow(self):
        self.assertEqual(encode(Fraction(1, 2**1075)), '0000000000000000')
        self.assertEqual(encode(Fraction(-3, 2**1075)), '8000000000000002')
        self.assertEqual(encode(Fraction(2**1024 - 2**970)), 'overflow')

    def test_decimal_rounding_ties_and_zero_sign(self):
        self.assertEqual(decimal_round('3ff4000000000000', 1, 'HalfEven'), '3ff3333333333333')
        self.assertEqual(decimal_round('3ff4000000000000', 1, 'HalfOdd'), '3ff4cccccccccccd')
        self.assertEqual(decimal_round('8000000000000000', 1, 'AwayFromZero'), '8000000000000000')

    def test_root_certificate_rejects_adjacent_wrong_result(self):
        certify_square_root('4000000000000000', '3ff6a09e667f3bcd', 'sqrt 2')
        with self.assertRaisesRegex(ValueError, 'nearest-even'):
            certify_square_root('4000000000000000', '3ff6a09e667f3bcc', 'sqrt 2')

    def test_rejects_wrong_fixture_expectation_and_type(self):
        with self.assertRaises(ValueError):
            equal(arithmetic('add', 1.0, 1.0), '3ff0000000000000', 'wrong sum')
        with self.assertRaises(ValueError):
            equal(1, True, 'wrong parity type')

    def test_rejects_missing_groups_or_out_of_range_operands(self):
        with self.assertRaises(ValueError):
            verify_basic({'arithmetic': []})
        with self.assertRaises(ValueError):
            native_operand('int', '2147483648', 32)


if __name__ == '__main__':
    unittest.main()
