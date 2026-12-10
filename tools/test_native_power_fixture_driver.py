"""Exercise the independent native-power fixture checker with known results."""
import unittest
from fractions import Fraction

from verify_native_power_fixtures import (certify_fractional, checked_power,
                                          integral_power, verify)


class NativePowerFixtureDriverTest(unittest.TestCase):
    def test_native_signed_integer_limits(self):
        for width in (32, 64):
            with self.subTest(width=width):
                self.assertEqual(checked_power(-2, width - 1, width), ['int', str(-(1 << (width - 1)))])
                self.assertEqual(checked_power(2, width - 1, width), ['overflow', None])
                self.assertEqual(checked_power(-1, (1 << (width - 1)) - 1, width), ['int', '-1'])
                self.assertEqual(checked_power(0, 0, width), ['int', '1'])

    def test_integral_power_preserves_underflow_sign_and_range(self):
        self.assertEqual(integral_power(-2, -1075), ['float', '8000000000000000'])
        self.assertEqual(integral_power(-2, -1074), ['float', '0000000000000001'])
        self.assertEqual(integral_power(-2, -(2**63 - 1)), ['float', '8000000000000000'])
        self.assertEqual(integral_power(-2, 2**63 - 1), ['overflow', None])
        self.assertEqual(integral_power(0, -1), ['division_by_zero', None])
        self.assertEqual(integral_power(0, 0), ['float', '3ff0000000000000'])

    def test_integral_exponent_precision_is_part_of_the_public_type(self):
        self.assertEqual(integral_power(-1, 2**63 - 1), ['float', 'bff0000000000000'])
        self.assertEqual(integral_power(-1, int(float(2**63 - 1))), ['float', '3ff0000000000000'])

    def test_certifies_roots_without_approximate_pow(self):
        certify_fractional(2, Fraction(1, 2), ['float', '3ff6a09e667f3bcd'], 'sqrt two')
        certify_fractional(16, Fraction(-3, 4), ['float', '3fc0000000000000'], 'reciprocal fourth root')
        for bits in ('3ff6a09e667f3bcc', '3ff6a09e667f3bce'):
            with self.subTest(bits=bits), self.assertRaisesRegex(ValueError, 'nearest-even'):
                certify_fractional(2, Fraction(1, 2), ['float', bits], 'wrong root')

    def test_fractional_domain_and_result_type(self):
        certify_fractional(-2, Fraction(1, 2), ['domain', None], 'negative base')
        certify_fractional(0, Fraction(-1, 4), ['division_by_zero', None], 'zero base')
        with self.assertRaises(ValueError):
            certify_fractional(-2, Fraction(1, 2), ['float', '0000000000000000'], 'wrong domain')
        with self.assertRaises(ValueError):
            certify_fractional(4, Fraction(1, 2), ['int', '2'], 'wrong type')

    def test_requires_complete_native_widths_and_groups(self):
        with self.assertRaisesRegex(ValueError, 'both native widths'):
            verify({'64': {}})
        with self.assertRaises(ValueError):
            verify({'32': {'ordinary': []}, '64': {}})


if __name__ == '__main__':
    unittest.main()
