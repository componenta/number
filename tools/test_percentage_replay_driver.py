import hashlib
from itertools import product
from pathlib import Path
import tempfile
import unittest
from mutation_report import validate_manifest


def make_manifest(root, entries, plugin_version='4.0.1'):
    lock = root / 'composer.lock'
    if not lock.exists():
        lock.write_text('{}\n')
    return dict(plugin_version=plugin_version, php_version='8.4.28', php_int_size=8,
                lock_sha256=hashlib.sha256(lock.read_bytes()).hexdigest(), entries=entries,
                compile_failures=[], worker_failures=[])


class PublicNumericReplayTest(unittest.TestCase):
    def test_manifest_retains_public_numeric_mutations_for_native_width_replay(self):
        for path, status in product(
            ('src/Percentage.php', 'src/NumericComparator.php'),
            ('untested', 'uncovered', 'timeout'),
        ):
            with self.subTest(path=path, status=status), tempfile.TemporaryDirectory() as temp:
                root = Path(temp)
                target = root / path
                target.parent.mkdir(parents=True)
                target.write_text('<?php\n$x = 1;\n')
                source = '<?php\n$x = 2;\n'
                entry = dict(ordinal=0, id='0000000000000001', path=path, line=2, end_line=2,
                             mutator='IncrementInteger', status=status, seconds=0.1,
                             timeout_diff='-1\n+2' if status == 'timeout' else None,
                             source=source, source_sha256=hashlib.sha256(source.encode()).hexdigest())
                result = dict(generated=1, files=1, tested=0, untested=0, uncovered=0, timeout=0, pending=0)
                result[status] = 1
                survivors = [] if status == 'timeout' else [
                    {k: entry[k] for k in ('id', 'path', 'line', 'mutator', 'status')}
                ]
                self.assertEqual(validate_manifest(root, result, make_manifest(root, [entry]), [path], survivors),
                                 {entry['id']})
                with self.assertRaisesRegex(ValueError, 'kernel mutation source'):
                    validate_manifest(root, result, make_manifest(root, [{**entry, 'source': None}]), [path], survivors)


if __name__ == '__main__':
    unittest.main()
