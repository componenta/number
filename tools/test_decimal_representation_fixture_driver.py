"""Check the independent decimal representation fixture validator."""
import copy
import unittest

from verify_decimal_representation_fixtures import (compare, integer_result,
                                                      representation, verify)


def fixture():
    return {'input': '-001.2300e2', 'equivalent': '-123', 'nextValue': '-124',
            'orderToNext': 1, 'sign': -1, 'coefficient': '123', 'order': [1, '3'],
            'scales': {'3': [0, '0'], '4': [-1, '1'], '5': [-1, '2']},
            'parity': 1, 'integer': {'32': ['value', '-123'], '64': ['value', '-123']},
            'plain': False}


class DecimalRepresentationFixtureDriverTest(unittest.TestCase):
    def test_known_representations_and_arbitrary_exponents(self):
        self.assertEqual(representation(' \t-001.2300e2\r\n'), (-1, '123', 3, 0, 5))
        self.assertEqual(representation('-0e' + '9' * 256), (0, '0', 0, 0, 1))
        self.assertEqual(compare(representation('1.2e' + '9' * 256),
                                 representation('1.20001e' + '9' * 256)), -1)
        self.assertEqual(compare(representation('-1.2e-100000000000000000000'),
                                 representation('-1.20001e-100000000000000000000')), 1)

    def test_native_range_and_fractional_classification(self):
        for width in (32, 64):
            boundary = 1 << (width - 1)
            self.assertEqual(integer_result(*representation(str(-boundary))[:4], width),
                             ['value', str(-boundary)])
            self.assertEqual(integer_result(*representation(str(boundary))[:4], width),
                             ['overflow', None])
            self.assertEqual(integer_result(*representation('1e-' + '9' * 256)[:4], width),
                             ['invalid', None])
            self.assertEqual(integer_result(*representation('1e' + '9' * 256)[:4], width),
                             ['overflow', None])

    def test_complete_row(self):
        self.assertEqual(verify([fixture()]), 10)

    def test_rejects_wrong_expected_fields(self):
        for field, wrong in [('orderToNext', -1), ('sign', True), ('coefficient', '124'),
                             ('order', [1, '4']), ('parity', 0), ('plain', True),
                             ('equivalent', '-124'), ('nextValue', '-122')]:
            with self.subTest(field=field), self.assertRaises(ValueError):
                verify([{**fixture(), field: wrong}])

    def test_rejects_incorrect_or_missing_scale_and_nested_type_coercion(self):
        for scale in ([False, '0'], [-1, '1']):
            row = fixture()
            row['scales']['3'] = scale
            with self.assertRaisesRegex(ValueError, '/scales'):
                verify([row])
        row = fixture()
        del row['scales']['3']
        with self.assertRaisesRegex(ValueError, '/scales'):
            verify([row])

    def test_rejects_missing_width_and_wrong_integer_classification(self):
        row = fixture()
        del row['integer']['32']
        with self.assertRaisesRegex(ValueError, 'missing native width'):
            verify([row])
        row = fixture()
        row['integer']['64'] = ['overflow', None]
        with self.assertRaisesRegex(ValueError, '/integer/64'):
            verify([row])

    def test_rejects_duplicates_and_empty_fixture(self):
        with self.assertRaisesRegex(ValueError, 'duplicate input'):
            verify([fixture(), copy.deepcopy(fixture())])
        with self.assertRaisesRegex(ValueError, 'Missing'):
            verify([])


if __name__ == '__main__':
    unittest.main()
