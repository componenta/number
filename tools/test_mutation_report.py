import json
from pathlib import Path
import tempfile
import unittest
from mutation_report import (collect, meets_killed_threshold, meets_threshold, parse_report,
                             parse_survivors, partition, validate_survivors)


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

    def test_timeouts_never_satisfy_the_explicitly_killed_gate(self):
        for tested, timeout, generated, expected in (
            (89, 1, 100, False), (89, 11, 100, False),
            (90, 0, 100, True), (90, 10, 100, True),
            (8999, 1, 10000, False), (9000, 0, 10000, True),
        ):
            with self.subTest(tested=tested, timeout=timeout, generated=generated):
                totals = dict(tested=tested, timeout=timeout, generated=generated)
                self.assertEqual(meets_killed_threshold(totals), expected)
                if expected:
                    self.assertTrue(meets_threshold(totals))

    def test_survivor_details_must_match_counts_and_source_partition(self):
        log = ('\x1b[31m   UNTESTED  src/A.php  > Line 29: DecrementInteger - ID: bf0f3a86be5f77bc\x1b[0m\n'
               '   UNCOVERED  src/B.php  > Line 20: RemoveArrayItem - ID: 348f48dbabddb751\n')
        survivors = parse_survivors(log)
        self.assertEqual(survivors, [
            dict(status='untested', path='src/A.php', line=29, mutator='DecrementInteger', id='bf0f3a86be5f77bc'),
            dict(status='uncovered', path='src/B.php', line=20, mutator='RemoveArrayItem', id='348f48dbabddb751'),
        ])
        result = dict(untested=1, uncovered=1)
        paths = ['src/A.php', 'src/B.php']
        self.assertEqual(validate_survivors(result, survivors, paths), {'bf0f3a86be5f77bc', '348f48dbabddb751'})
        for invalid in (
            [], survivors[:1],
            [survivors[0], {**survivors[1], 'id': survivors[0]['id']}],
            [survivors[0], {**survivors[1], 'path': 'src/C.php'}],
            [survivors[0], {**survivors[1], 'status': 'untested'}],
            [survivors[0], {**survivors[1], 'line': 0}],
            [survivors[0], {**survivors[1], 'id': 'not-an-id'}],
        ):
            with self.subTest(invalid=invalid), self.assertRaises(ValueError):
                validate_survivors(result, invalid, paths)
        self.assertEqual(validate_survivors(dict(untested=0, uncovered=0), [], paths), set())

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
                survivors = [dict(status='untested', path=shard['paths'][0], line=1,
                                  mutator='DecrementInteger', id=f"{shard['shard'] + 1:016x}")]
                (directory / f"{shard['shard']}.json").write_text(json.dumps({
                    **shard, 'revision': 'abc', 'exit_code': 0, 'result': result, 'survivors': survivors,
                }))
            self.assertEqual(collect(root, directory, 2, 'abc')['tested'], 18)
            with self.assertRaises(ValueError):
                collect(root, directory, 2, 'wrong')
            report = directory / '1.json'
            payload = json.loads(report.read_text())
            original = json.loads(report.read_text())
            payload['paths'] = plan[0]['paths']
            report.write_text(json.dumps(payload))
            with self.assertRaises(ValueError):
                collect(root, directory, 2, 'abc')
            duplicate = json.loads((directory / '0.json').read_text())['survivors'][0]['id']
            original['survivors'][0]['id'] = duplicate
            report.write_text(json.dumps(original))
            with self.assertRaisesRegex(ValueError, 'Duplicate survivor identity across shards'):
                collect(root, directory, 2, 'abc')
            report.unlink()
            with self.assertRaises(ValueError):
                collect(root, directory, 2, 'abc')


if __name__ == '__main__':
    unittest.main()
