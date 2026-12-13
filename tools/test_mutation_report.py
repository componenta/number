import hashlib
import json
from pathlib import Path
import tempfile
import unittest
from unittest.mock import patch
from contextlib import redirect_stdout, redirect_stderr
from io import StringIO
from subprocess import CompletedProcess
from replay_native32_mutations import classify_result, main as replay_main, validate_replay_count
from mutation_report import (DEFAULT_SHARD_COUNT, collect, meets_killed_threshold, meets_threshold, parse_report,
                             parse_survivors, partition, validate_survivors, validate_manifest,
                             main as mutation_report_main, report_totals, run_local, run_shard, snapshot,
                             load_replay_kernel_paths, REPLAY_KERNEL_PATHS)


def make_manifest(root, entries, plugin_version='4.0.1'):
    lock = root / 'composer.lock'
    if not lock.exists():
        lock.write_text('{}\n')
    return dict(plugin_version=plugin_version, php_version='8.4.28', php_int_size=8,
                lock_sha256=hashlib.sha256(lock.read_bytes()).hexdigest(), entries=entries,
                compile_failures=[], worker_failures=[])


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

    def test_compiler_rejection_remains_generated_without_credit_for_a_test(self):
        totals = dict(tested=90, timeout=0, generated=100, compiler_rejections={'src/A.php': 1})
        self.assertTrue(meets_threshold(totals))
        self.assertFalse(meets_killed_threshold(totals))
        self.assertTrue(meets_killed_threshold({**totals, 'tested': 91}))

    def test_worker_failure_remains_generated_without_credit_for_a_test(self):
        totals = dict(tested=90, timeout=0, generated=100, unverified_detections={'src/A.php': 1})
        self.assertTrue(meets_threshold(totals))
        self.assertFalse(meets_killed_threshold(totals))
        self.assertTrue(meets_killed_threshold({**totals, 'tested': 91}))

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

    def test_manifest_cross_checks_all_statuses_and_architecture_sources(self):
        with tempfile.TemporaryDirectory() as temp:
            root = Path(temp)
            path = 'src/Internal/UnsignedDecimal.php'
            target = root / path
            target.parent.mkdir(parents=True)
            target.write_text('<?php\n$x = PHP_INT_SIZE >= 8 ? 1_000_000_000 : 10_000;\n')
            source = '<?php\n$x = PHP_INT_SIZE >= 8 ? 1_000_000_000 : 9_999;\n'
            uncovered = dict(ordinal=0, id='0000000000000001', path=path, line=2, end_line=2,
                             mutator='DecrementInteger', status='uncovered', seconds=0, timeout_diff=None,
                             source=source, source_sha256=hashlib.sha256(source.encode()).hexdigest())
            tested = {**uncovered, 'ordinal': 1, 'id': '0000000000000002', 'status': 'tested',
                      'source': None}
            timeout = {**uncovered, 'ordinal': 2, 'id': '0000000000000003', 'line': 1, 'end_line': 1,
                       'status': 'timeout', 'seconds': 12.5, 'timeout_diff': '-old\n+new', 'source': source}
            manifest = make_manifest(root, [uncovered, tested, timeout])
            result = dict(generated=3, files=1, tested=1, untested=0, uncovered=1, timeout=1, pending=0)
            survivors = [{k: uncovered[k] for k in ('id', 'path', 'line', 'mutator', 'status')}]
            self.assertEqual(validate_manifest(root, result, manifest, [path], survivors),
                             {e['id'] for e in manifest['entries']})
            rejected_source = '<?php\n[] = [1];\n'
            rejected_tested = {**tested, 'source_sha256': hashlib.sha256(rejected_source.encode()).hexdigest()}
            rejected = {**manifest, 'entries': [uncovered, rejected_tested, timeout], 'compile_failures': [dict(
                ordinal=1, source=rejected_source, diagnostic='Fatal error: Cannot use empty list\nErrors parsing variant.php',
            )]}
            self.assertEqual(validate_manifest(root, result, rejected, [path], survivors),
                             {e['id'] for e in manifest['entries']})
            failed_worker = dict(ordinal=1, id=tested['id'], path=path, status='tested', exit_code=1,
                                 result=None, output='', error='Worker failed')
            self.assertEqual(validate_manifest(root, result, {**manifest, 'worker_failures': [failed_worker]},
                                               [path], survivors), {e['id'] for e in manifest['entries']})
            with self.assertRaises(ValueError):
                validate_manifest(root, result, {**rejected, 'worker_failures': [failed_worker]}, [path], survivors)
            for record in (
                {**rejected['compile_failures'][0], 'ordinal': 0},
                {**rejected['compile_failures'][0], 'source': rejected_source + '\n'},
                {**rejected['compile_failures'][0], 'diagnostic': 'PHP process could not start'},
            ):
                with self.subTest(compiler_record=record), self.assertRaises(ValueError):
                    validate_manifest(root, result, {**rejected, 'compile_failures': [record]}, [path], survivors)
            for replacement in (
                {**uncovered, 'source': None, 'source_sha256': None},
                {**uncovered, 'source': '<?php broken'},
                {**uncovered, 'seconds': float('nan')},
                {**uncovered, 'end_line': 3},
                {**uncovered, 'id': tested['id'], 'source': source + '\n',
                 'source_sha256': hashlib.sha256((source + '\n').encode()).hexdigest()},
                {**uncovered, 'ordinal': 2},
                {**uncovered, 'status': 'tested', 'source': None, 'source_sha256': None},
            ):
                with self.subTest(replacement=replacement), self.assertRaises(ValueError):
                    validate_manifest(root, result, {**manifest, 'entries': [replacement, tested, timeout]}, [path], survivors)
            with self.assertRaises(ValueError):
                validate_manifest(root, result, {**manifest, 'entries': [uncovered, tested]}, [path], survivors)
            with self.assertRaises(ValueError):
                validate_manifest(root, result, manifest, [path], [{**survivors[0], 'line': 1}])
            # The timeout is on a line without architecture constants.
            # Its source must still be retained for native replay.
            with self.assertRaisesRegex(ValueError, 'kernel mutation source'):
                validate_manifest(root, result, {**manifest, 'entries': [
                    uncovered, tested, {**timeout, 'source': None}]}, [path], survivors)

    def test_manifest_retains_every_registered_native_width_survivor(self):
        for path in sorted(REPLAY_KERNEL_PATHS):
            with self.subTest(path=path):
                with tempfile.TemporaryDirectory() as temp:
                    root = Path(temp)
                    target = root / path
                    target.parent.mkdir(parents=True)
                    target.write_text('<?php\n$x = 1;\n')
                    source = '<?php\n$x = 2;\n'
                    entry = dict(ordinal=0, id='0000000000000001', path=path, line=2, end_line=2,
                                 mutator='IncrementInteger', status='untested', seconds=0.1, timeout_diff=None,
                                 source=source, source_sha256=hashlib.sha256(source.encode()).hexdigest())
                    result = dict(generated=1, files=1, tested=0, untested=1, uncovered=0, timeout=0, pending=0)
                    survivors = [{k: entry[k] for k in ('id', 'path', 'line', 'mutator', 'status')}]
                    self.assertEqual(validate_manifest(root, result, make_manifest(root, [entry]), [path], survivors),
                                     {entry['id']})
                    with self.assertRaisesRegex(ValueError, 'kernel mutation source'):
                        validate_manifest(root, result, make_manifest(root, [{**entry, 'source': None}]), [path], survivors)

    def test_replay_registry_contains_all_new_native_width_contracts(self):
        self.assertTrue({
            'src/NumberParser.php',
            'src/IntegerMath.php',
            'src/Internal/Binary64Arithmetic.php',
            'src/Internal/NumericValueComparator.php',
        } <= REPLAY_KERNEL_PATHS)

    def test_replay_registry_rejects_empty_duplicate_and_non_source_paths(self):
        with tempfile.TemporaryDirectory() as temp:
            path = Path(temp) / 'paths.json'
            path.write_text(json.dumps(['src/NumberParser.php', 'src/Internal/Binary64Arithmetic.php']))
            self.assertEqual(load_replay_kernel_paths(path), {
                'src/NumberParser.php', 'src/Internal/Binary64Arithmetic.php',
            })
            for invalid in (
                [], {}, {'0': 'src/NumberParser.php'},
                ['src/NumberParser.php', 'src/NumberParser.php'],
                ['../src/NumberParser.php'], ['src/../NumberParser.php'],
                ['src/NumberParser.json'], ['src//NumberParser.php'], [42],
            ):
                path.write_text(json.dumps(invalid))
                with self.subTest(invalid=invalid), self.assertRaises(ValueError):
                    load_replay_kernel_paths(path)

    def test_native_replay_never_counts_crashes_or_warnings_as_numeric_mismatches(self):
        def process(code, payload, stderr=''):
            return CompletedProcess([], code, json.dumps(payload), stderr)
        passed = dict(status='passed', checks=10)
        mismatch = dict(status='mismatch', label='division/1', checks=2, expected=True, actual=False)
        error = dict(status='error', type='TypeError', checks=0)
        self.assertEqual(classify_result(process(0, passed)), passed)
        self.assertEqual(classify_result(process(1, mismatch)), mismatch)
        strict_type = {**mismatch, 'expected': 1, 'actual': True}
        self.assertEqual(classify_result(process(1, strict_type)), strict_type)
        self.assertEqual(classify_result(process(2, error)), error)
        for result in (process(1, mismatch, 'PHP Warning: overflow'), process(255, mismatch),
                       process(0, mismatch), process(0, dict(status='passed', checks=0)),
                       process(1, {**mismatch, 'actual': True}),
                       process(1, dict(status='mismatch', checks=1)),
                       CompletedProcess([], 1, 'not json', '')):
            self.assertEqual(classify_result(result)['status'], 'error')
        for code in (3, 125, 126, 127):
            with self.assertRaises(RuntimeError):
                classify_result(CompletedProcess([], code, '', 'container failed'))

    def test_manifest_preserves_identical_pest_id_occurrences_without_hiding_conflicts(self):
        with tempfile.TemporaryDirectory() as temp:
            root = Path(temp)
            path = 'src/A.php'
            (root / 'src').mkdir()
            (root / path).write_text('<?php\nreturn [1, 1];\n')
            entry = dict(ordinal=0, id='0000000000000001', path=path, line=2, end_line=2,
                         mutator='RemoveArrayItem', status='untested', seconds=0.1,
                         timeout_diff=None, source=None, source_sha256='a' * 64)
            other = {**entry, 'ordinal': 1}
            survivors = [{k: entry[k] for k in ('id', 'path', 'line', 'mutator', 'status')}] * 2
            result = dict(generated=2, files=1, tested=0, untested=2, uncovered=0, timeout=0, pending=0)
            manifest = make_manifest(root, [entry, other])
            self.assertEqual(validate_survivors(result, survivors, [path]), {entry['id']})
            self.assertEqual(validate_manifest(root, result, manifest, [path], survivors), {entry['id']})
            for replacement in ({**other, 'source_sha256': 'b' * 64}, {**other, 'ordinal': 0}):
                with self.assertRaises(ValueError):
                    validate_manifest(root, result, {**manifest, 'entries': [entry, replacement]}, [path], survivors)
            with self.assertRaises(ValueError):
                validate_manifest(root, result, manifest, [path], survivors[:1])

    def test_manifest_rejects_silently_omitted_sources(self):
        with tempfile.TemporaryDirectory() as temp:
            root = Path(temp)
            (root / 'src/Exception').mkdir(parents=True)
            a, b = 'src/A.php', 'src/B.php'
            empty = 'src/Exception/NumberExceptionInterface.php'
            for path in (a, b):
                (root / path).write_text('<?php\nreturn 1;\n')
            (root / empty).write_bytes(b'<?php\n\ndeclare(strict_types=1);\n\nnamespace Componenta\\Number\\Exception;\n\ninterface NumberExceptionInterface extends \\Throwable {}\n')
            entry = dict(ordinal=0, id='0000000000000001', path=a, line=2, end_line=2,
                         mutator='IncrementInteger', status='tested', seconds=0.1,
                         timeout_diff=None, source=None, source_sha256='a' * 64)
            result = dict(generated=1, files=1, tested=1, untested=0, uncovered=0, timeout=0, pending=0)
            manifest = make_manifest(root, [entry])
            self.assertEqual(validate_manifest(root, result, manifest, [a, empty], []), {entry['id']})
            with self.assertRaisesRegex(ValueError, 'No generated mutations'):
                validate_manifest(root, result, manifest, [a, b, empty], [])
            with self.assertRaisesRegex(ValueError, 'file count differs'):
                validate_manifest(root, {**result, 'files': 2}, manifest, [a, empty], [])
            (root / empty).write_text('<?php\nreturn 2;\n')
            with self.assertRaisesRegex(ValueError, 'No generated mutations'):
                validate_manifest(root, result, manifest, [a, empty], [])

    def test_manifest_accepts_only_the_reviewed_case_only_enum_without_generated_mutations(self):
        with tempfile.TemporaryDirectory() as temp:
            root = Path(temp)
            (root / 'src').mkdir()
            path = 'src/A.php'
            enum = 'src/NativeResultMode.php'
            (root / path).write_text('<?php\nreturn 1;\n')
            reviewed = (Path(__file__).resolve().parents[1] / enum).read_bytes()
            (root / enum).write_bytes(reviewed)
            entry = dict(ordinal=0, id='0000000000000001', path=path, line=2, end_line=2,
                         mutator='IncrementInteger', status='tested', seconds=0.1,
                         timeout_diff=None, source=None, source_sha256='a' * 64)
            result = dict(generated=1, files=1, tested=1, untested=0, uncovered=0, timeout=0, pending=0)
            manifest = make_manifest(root, [entry])
            self.assertEqual(validate_manifest(root, result, manifest, [path, enum], []), {entry['id']})
            # A source change must not silently inherit the zero-generation
            # allowance, even when it is still named NativeResultMode.php.
            (root / enum).write_bytes(reviewed.rstrip()[:-1] + b'    public function value(): int { return 1; }\n}\n')
            with self.assertRaisesRegex(ValueError, 'No generated mutations'):
                validate_manifest(root, result, manifest, [path, enum], [])

    def test_native_replay_requires_complete_passes_and_real_mismatch_positions(self):
        validate_replay_count(dict(status='passed', checks=10), 10)
        validate_replay_count(dict(status='mismatch', checks=1), 10)
        validate_replay_count(dict(status='mismatch', checks=10), 10)
        validate_replay_count(dict(status='timeout'), 10)
        validate_replay_count(dict(status='error', checks=0), 10)
        for invalid in (
            dict(status='passed', checks=9), dict(status='passed', checks=11),
            dict(status='mismatch', checks=0), dict(status='mismatch', checks=11),
        ):
            with self.subTest(invalid=invalid), self.assertRaises(RuntimeError):
                validate_replay_count(invalid, 10)

    def test_native_replay_accepts_the_last_default_shard(self):
        with tempfile.TemporaryDirectory() as temp:
            root = Path(temp)
            (root / 'src').mkdir()
            for index in range(DEFAULT_SHARD_COUNT):
                (root / f'src/Sample{index}.php').write_text('<?php\nreturn 1;\n')

            stdout = StringIO()
            with patch('sys.argv', ['mutation_report.py', '--root', str(root), 'plan']), redirect_stdout(stdout):
                self.assertEqual(mutation_report_main(), 0)
            shard = json.loads(stdout.getvalue())['include'][-1]
            self.assertEqual(shard['shard'], DEFAULT_SHARD_COUNT - 1)

            entry = dict(ordinal=0, id='0000000000000001', path=shard['paths'][0], line=2, end_line=2,
                         mutator='IncrementInteger', status='tested', seconds=0.1, timeout_diff=None,
                         source=None, source_sha256='a' * 64)
            report = root / 'mutation.json'
            output = root / 'native32.json'
            report.write_text(json.dumps({
                **shard, 'revision': 'abc', 'survivors': [], 'manifest': make_manifest(root, [entry]),
                'result': parse_report('1 Mutations for 1 Files created\nMutations: 1 tested\nScore: 100.00%\n'),
            }))
            invocation = ['replay_native32_mutations.py', '--report', str(report), '--output', str(output),
                          '--revision', 'abc', '--shard', str(shard['shard'])]
            with patch('sys.argv', invocation), patch('replay_native32_mutations.ROOT', root):
                replay_main()
            self.assertEqual(json.loads(output.read_text())['shard'], shard['shard'])

    def test_unsigned_binary_runs_in_series_without_forwarded_process_options(self):
        with tempfile.TemporaryDirectory() as temp:
            root = Path(temp)
            binary = 'src/Internal/UnsignedBinary.php'
            ordinary = 'src/Number.php'
            for path in (binary, ordinary):
                source = root / path
                source.parent.mkdir(parents=True, exist_ok=True)
                source.write_text('<?php\nreturn 1;\n')

            for group in partition(root, 2):
                path, = group['paths']
                with self.subTest(path=path), redirect_stdout(StringIO()), \
                        patch('mutation_report.subprocess.Popen', side_effect=RuntimeError('Captured command')) as spawn:
                    with self.assertRaisesRegex(RuntimeError, 'Captured command'):
                        run_shard(root, 2, group['shard'], 'abc', root / 'report.json')
                command = spawn.call_args.args[0]
                self.assertIn('--everything', command)
                self.assertIn(f'--path={path}', command)
                self.assertEqual('--parallel' in command, path != binary)
                self.assertFalse(any(argument.startswith('--processes') for argument in command))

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
            for shard in plan:
                result = parse_report(f"10 Mutations for {len(shard['paths'])} Files created\nMutations: 1 untested, 9 tested\nScore: 90.00%\n")
                survivors = [dict(status='untested', path=shard['paths'][0], line=1,
                                  mutator='DecrementInteger', id=f"{shard['shard'] + 1:016x}")]
                entries = [{**survivors[0], 'ordinal': 0, 'end_line': 1, 'seconds': 0.1, 'timeout_diff': None,
                            'source': None, 'source_sha256': 'a' * 64}]
                for k in range(9):
                    entries.append({**entries[0], 'ordinal': k + 1,
                                    'id': f"{100 + 10 * shard['shard'] + k:016x}", 'status': 'tested',
                                    'path': shard['paths'][k % len(shard['paths'])]})
                manifest = make_manifest(root, entries)
                (directory / f"{shard['shard']}.json").write_text(json.dumps({
                    **shard, 'revision': 'abc', 'exit_code': 0, 'result': result, 'survivors': survivors, 'manifest': manifest,
                }))
            totals = collect(root, directory, 2, 'abc')
            self.assertEqual(totals['tested'], 18)
            self.assertEqual(set(totals['file_counts']), set(paths))
            self.assertEqual(sum(totals['file_counts'].values()), 20)
            self.assertEqual(set(totals['file_status_counts']), set(paths))
            self.assertEqual(sum(c['tested'] for c in totals['file_status_counts'].values()), 18)
            self.assertEqual(sum(c['untested'] for c in totals['file_status_counts'].values()), 2)
            for path, counts in totals['file_status_counts'].items():
                self.assertEqual(sum(counts.values()), totals['file_counts'][path])
            report = directory / '1.json'
            original = json.loads(report.read_text())
            report.write_text(json.dumps({**original, 'manifest': {**original['manifest'], 'plugin_version': '4.0.2'}}))
            with self.assertRaisesRegex(ValueError, 'toolchain differs'):
                collect(root, directory, 2, 'abc')
            report.write_text(json.dumps({**original, 'manifest': {**original['manifest'], 'lock_sha256': '0' * 64}}))
            with self.assertRaisesRegex(ValueError, 'dependency lock mismatch'):
                collect(root, directory, 2, 'abc')
            report.write_text(json.dumps(original))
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

    def test_reporting_uses_strict_gate_and_per_file_timeout_counts(self):
        for tested, timeout, expected in ((89, 1, 1), (90, 0, 0)):
            totals = dict(generated=100, tested=tested, timeout=timeout,
                          file_status_counts={
                              'src/Kernel.php': dict(tested=tested, timeout=timeout,
                                                     untested=10, uncovered=0, pending=0),
                              'src/Exception/Empty.php': dict(tested=0, timeout=0,
                                                               untested=0, uncovered=0, pending=0),
                          })
            stdout, stderr = StringIO(), StringIO()
            with redirect_stdout(stdout), redirect_stderr(stderr):
                self.assertEqual(report_totals(totals), expected)
            self.assertIn(f'src/Kernel.php: {tested}.00%', stdout.getvalue())
            self.assertIn('src/Exception/Empty.php: n/a', stdout.getvalue())

    def test_local_snapshot_detects_changes_and_uses_validated_collect(self):
        with tempfile.TemporaryDirectory() as temp:
            root = Path(temp)
            (root / 'src').mkdir()
            (root / 'tests').mkdir()
            for name in ('composer.json', 'composer.lock', 'phpunit.xml'):
                (root / name).write_text(name)
            (root / 'src/A.php').write_text('<?php return 1;')
            (root / 'tests/A.php').write_text('<?php return 1;')
            original = snapshot(root)
            reports = root / 'reports'
            reports.mkdir()
            with patch('mutation_report.tempfile.mkdtemp', return_value=str(reports)), \
                    patch('mutation_report.run_shard') as shard, \
                    patch('mutation_report.collect', return_value={'tested': 1}) as collect_mock, \
                    redirect_stdout(StringIO()):
                self.assertEqual(run_local(root, 1), {'tested': 1})
                shard.assert_called_once_with(root.resolve(), 1, 0, 'local-' + original,
                                              reports / 'mutation-0.json')
                collect_mock.assert_called_once_with(root.resolve(), reports, 1, 'local-' + original)
            def change(*args):
                (root / 'tests/A.php').write_text('<?php return 2;')
            with patch('mutation_report.tempfile.mkdtemp', return_value=str(reports)), \
                    patch('mutation_report.run_shard', side_effect=change), \
                    patch('mutation_report.collect') as collect_mock, redirect_stdout(StringIO()):
                with self.assertRaisesRegex(ValueError, 'inputs changed'):
                    run_local(root, 1)
                collect_mock.assert_not_called()
            self.assertNotEqual(snapshot(root), original)


if __name__ == '__main__':
    unittest.main()
