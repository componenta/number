import json
from pathlib import Path
import tempfile
import unittest
from mutation_report import collect, meets_threshold, parse_report, partition


class MutationReportTest(unittest.TestCase):
    def test_counts_use_all_mutations_and_keep_timeout_separate(self):
        report = parse_report('\x1b[32m100 Mutations for 2 Files created\x1b[0m\n'
                              'Mutations: 4 untested, 5 uncovered, 1 timeout, 90 tested\nScore: 91.00%\n')
        self.assertEqual(report, dict(generated=100, files=2, untested=4, uncovered=5, timeout=1, tested=90, pending=0))

    def test_rejects_incomplete_or_inconsistent_reports(self):
        for log in (
            '',
            '100 Mutations for 2 Files created\nMutations: 90 tested\nScore: 90.00%\n',
            '100 Mutations for 2 Files created\nMutations: 10 pending, 90 tested\nScore: 90.00%\n',
            '100 Mutations for 2 Files created\nMutations: 10 untested, 90 tested\nScore: 99.00%\n',
            '100 Mutations for 2 Files created\nMutations: 5 untested, 5 untested, 90 tested\nScore: 90.00%\n',
            '0 Mutations for 0 Files created\nMutations: 0 tested\nScore: 0.00%\n',
        ):
            with self.subTest(log=log), self.assertRaises(ValueError):
                parse_report(log)

    def test_global_gate_uses_weighted_counts_and_exact_boundary(self):
        self.assertTrue(meets_threshold(dict(tested=89, timeout=1, generated=100)))
        self.assertFalse(meets_threshold(dict(tested=8999, timeout=0, generated=10000)))
        self.assertTrue(meets_threshold(dict(tested=9000, timeout=0, generated=10000)))
        # One perfect small shard cannot hide a large weak shard.
        self.assertFalse(meets_threshold(dict(tested=10 + 80, timeout=0, generated=10 + 100)))

    def test_partition_and_collection_fail_closed(self):
        with tempfile.TemporaryDirectory() as temp:
            root = Path(temp)
            (root / 'src/Internal').mkdir(parents=True)
            (root / 'reports').mkdir()
            for i, name in enumerate(('A.php', 'B.php', 'Internal/C.php', 'Internal/D.php', 'E.php')):
                (root / 'src' / name).write_text('x' * (i + 1))
            plan = partition(root, 2)
            paths = [path for shard in plan for path in shard['paths']]
            self.assertEqual(sorted(paths), sorted(p.relative_to(root).as_posix() for p in (root / 'src').rglob('*.php')))
            directory = root / 'reports'
            result = parse_report('10 Mutations for 1 Files created\nMutations: 1 untested, 9 tested\nScore: 90.00%\n')
            for shard in plan:
                (directory / f"{shard['shard']}.json").write_text(json.dumps({**shard, 'revision': 'abc', 'exit_code': 0, 'result': result}))
            self.assertEqual(collect(root, directory, 2, 'abc')['tested'], 18)
            with self.assertRaises(ValueError):
                collect(root, directory, 2, 'wrong')
            report = directory / '1.json'
            payload = json.loads(report.read_text())
            payload['paths'] = plan[0]['paths']
            report.write_text(json.dumps(payload))
            with self.assertRaises(ValueError):
                collect(root, directory, 2, 'abc')
            report.unlink()
            with self.assertRaises(ValueError):
                collect(root, directory, 2, 'abc')


if __name__ == '__main__':
    unittest.main()
