#!/usr/bin/env python3
"""Replay all surviving Pest numerical-kernel mutations on native linux/386 PHP.

Each candidate is executed in a fresh network-disabled container.
Mismatches, runtime failures and timeouts are reported separately.
None of these results changes the 64-bit Pest score or its 90% gate.
"""
import argparse
import hashlib
import json
from pathlib import Path
import subprocess
import tempfile
import uuid

from mutation_report import DEFAULT_SHARD_COUNT, partition, validate_manifest

IMAGE = 'php:8.4.28-cli-trixie'
ROOT = Path(__file__).resolve().parents[1]


def execute(root, directory, path, source=None, digest=None):
    name = 'number-mutant-' + uuid.uuid4().hex
    command = ['docker', 'run', '--rm', '--name', name, '--platform', 'linux/386',
               '--network', 'none', '--memory', '256m', '--pids-limit', '64',
               '-v', f'{root}:/number:ro', '-v', f'{directory}:/mutants:ro',
               '-w', '/number', IMAGE, 'php']
    if source is not None:
        if digest is None:
            raise ValueError('Replay requires the expected source digest')
        command += ['-d', f'auto_prepend_file=/mutants/{source}']
    command += ['/number/tools/verify_native_mutation.php', path]
    if source is not None:
        command += [f'/mutants/{source}', digest]
    try:
        result = subprocess.run(command, capture_output=True, text=True, errors='replace', timeout=30)
    except subprocess.TimeoutExpired:
        subprocess.run(['docker', 'rm', '-f', name], capture_output=True, timeout=15, check=False)
        return {'status': 'timeout'}
    return classify_result(result)


def classify_result(result):
    if result.returncode in (3, 125, 126, 127):
        raise RuntimeError(f'Replay infrastructure failed: {result.stderr[:1000]}')
    try:
        payload = json.loads(result.stdout)
    except ValueError:
        payload = None
    if isinstance(payload, dict) and type(payload.get('checks')) is int:
        status = payload.get('status')
        if result.returncode == 0 and status == 'passed' and payload['checks'] > 0 and not result.stderr:
            return payload
        if (result.returncode == 1 and status == 'mismatch' and payload['checks'] > 0 and not result.stderr
                and 'expected' in payload and 'actual' in payload
                and json.dumps(payload['expected'], sort_keys=True) != json.dumps(payload['actual'], sort_keys=True)):
            return payload
        if result.returncode == 2 and status == 'error':
            return payload
    # Warnings, crashes and malformed output must not count as a
    # mathematical mismatch. Preserve diagnostic context instead.
    return {'status': 'error', 'exit_code': result.returncode,
            'diagnostic': (result.stderr + result.stdout)[:800]}



def validate_replay_count(outcome, expected_count):
    # A passing replay must execute the complete baseline contract set.
    # A mismatch may stop early, but cannot occur after its end.
    status = outcome['status']
    if status == 'passed' and outcome['checks'] != expected_count:
        raise RuntimeError('Passing replay did not execute the complete baseline')
    if status == 'mismatch' and not 0 < outcome['checks'] <= expected_count:
        raise RuntimeError('Mismatch outside baseline contract set')


def smoke_check():
    """Exercise the real preload and outcome validation independently of Pest."""
    path = 'src/Internal/UnsignedDecimal.php'
    source = (ROOT / path).read_text()
    with tempfile.TemporaryDirectory(prefix='number-native-replay-smoke-') as temp:
        directory = Path(temp)
        baseline = execute(ROOT, directory, path)
        if baseline['status'] != 'passed':
            raise RuntimeError(f'Smoke baseline failed: {baseline}')
        # Corrupt the shared 32-bit limb base while keeping its decimal width.
        before = ': [10_000, 4,'
        after = ': [9_999, 4,'
        if source.count(before) != 1:
            raise RuntimeError('Stale native replay smoke fault')
        for label, content in (
            ('unchanged', source),
            ('wrong-limb-base', source.replace(before, after, 1)),
        ):
            filename = label + '.php'
            (directory / filename).write_text(content, encoding='utf-8')
            digest = hashlib.sha256(content.encode()).hexdigest()
            outcome = execute(ROOT, directory, path, filename, digest)
            validate_replay_count(outcome, baseline['checks'])
            expected = 'passed' if label == 'unchanged' else 'mismatch'
            if outcome['status'] != expected:
                raise RuntimeError(f'Native replay smoke {label}: {outcome}')
            print(f"Native replay smoke {label}: {outcome['status']} ({outcome['checks']} checks)", flush=True)
        try:
            execute(ROOT, directory, path, 'unchanged.php', '0' * 64)
        except RuntimeError as error:
            if 'source identity mismatch' not in str(error):
                raise
            print('Native replay smoke: rejected an incorrect source digest', flush=True)
        else:
            raise RuntimeError('Native replay accepted incorrect source digest')
        # A harmless PHP file with no class definition must never fall
        # through to the original source through the autoloader.
        missing = '<?php\n'
        (directory / 'missing-class.php').write_text(missing, encoding='utf-8')
        try:
            execute(ROOT, directory, path, 'missing-class.php', hashlib.sha256(missing.encode()).hexdigest())
        except RuntimeError as error:
            if 'mutated class to be preloaded' not in str(error):
                raise
            print('Native replay smoke: rejected missing mutated class', flush=True)
        else:
            raise RuntimeError('Native replay accepted missing class')


def percentage_smoke_check():
    """Verify that the Percentage replay actually detects a wrong public result."""
    path = 'src/Percentage.php'
    source = (ROOT / path).read_text(encoding='utf-8')
    before = '+ intdiv(($count % 100) * $integer, 100);'
    after = '+ intdiv(($count % 100) * $integer, 101);'
    if source.count(before) != 1:
        raise RuntimeError('Stale Percentage replay smoke fault')
    with tempfile.TemporaryDirectory(prefix='number-native-percentage-smoke-') as temp:
        directory = Path(temp)
        baseline = execute(ROOT, directory, path)
        if baseline['status'] != 'passed':
            raise RuntimeError(f'Percentage smoke baseline failed: {baseline}')
        for label, content, expected in (
            ('unchanged', source, 'passed'),
            ('wrong-percentage', source.replace(before, after, 1), 'mismatch'),
        ):
            filename = label + '.php'
            (directory / filename).write_text(content, encoding='utf-8')
            digest = hashlib.sha256(content.encode()).hexdigest()
            outcome = execute(ROOT, directory, path, filename, digest)
            validate_replay_count(outcome, baseline['checks'])
            if outcome['status'] != expected:
                raise RuntimeError(f'Percentage replay smoke {label}: {outcome}')
            print(f"Percentage replay smoke {label}: {outcome['status']} ({outcome['checks']} checks)", flush=True)


def comparator_smoke_check():
    """Detect a reversed public ordering on the actual 32-bit PHP path."""
    path = 'src/NumericComparator.php'
    source = (ROOT / path).read_text(encoding='utf-8')
    before = 'return (float) $integer <=> $floating;'
    after = 'return $floating <=> (float) $integer;'
    if source.count(before) != 1:
        raise RuntimeError('Stale native comparison replay smoke fault')
    with tempfile.TemporaryDirectory(prefix='number-native-comparison-smoke-') as temp:
        directory = Path(temp)
        baseline = execute(ROOT, directory, path)
        if baseline['status'] != 'passed':
            raise RuntimeError(f'Native comparison smoke baseline failed: {baseline}')
        for label, content, expected in (
            ('unchanged', source, 'passed'),
            ('reversed-comparison', source.replace(before, after, 1), 'mismatch'),
        ):
            filename = label + '.php'
            (directory / filename).write_text(content, encoding='utf-8')
            digest = hashlib.sha256(content.encode()).hexdigest()
            outcome = execute(ROOT, directory, path, filename, digest)
            validate_replay_count(outcome, baseline['checks'])
            if outcome['status'] != expected:
                raise RuntimeError(f'Native comparison replay smoke {label}: {outcome}')
            print(f"Native comparison replay smoke {label}: {outcome['status']} ({outcome['checks']} checks)", flush=True)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--report', type=Path)
    parser.add_argument('--output', type=Path)
    parser.add_argument('--revision')
    parser.add_argument('--shard', type=int)
    parser.add_argument('--count', type=int, default=None,
                        help='Partition count used to generate the report (default: full audit plan)')
    parser.add_argument('--smoke', action='store_true')
    args = parser.parse_args()
    if args.smoke:
        if any(value is not None for value in (args.report, args.output, args.revision, args.shard, args.count)):
            parser.error('--smoke is independent of report replay')
        smoke_check()
        percentage_smoke_check()
        comparator_smoke_check()
        return
    if any(value is None for value in (args.report, args.output, args.revision, args.shard)):
        parser.error('--report, --output, --revision and --shard are required for replay')
    report = json.loads(args.report.read_text())
    plan = partition(ROOT, DEFAULT_SHARD_COUNT if args.count is None else args.count)
    if (args.shard not in range(len(plan)) or report['shard'] != args.shard
            or report['revision'] != args.revision or report['paths'] != plan[args.shard]['paths']):
        raise ValueError('Replay revision or shard identity mismatch')
    validate_manifest(ROOT, report['result'], report['manifest'], report['paths'], report['survivors'])
    candidates = [e for e in report['manifest']['entries'] if e['source'] is not None]
    results = []
    baselines = {}
    if candidates:
        subprocess.run(['docker', 'pull', '--platform', 'linux/386', IMAGE], check=True, timeout=180)
        with tempfile.TemporaryDirectory(prefix='number-native-mutants-') as temp:
            directory = Path(temp)
            for path in sorted({e['path'] for e in candidates}):
                baseline = execute(ROOT, directory, path)
                if baseline['status'] != 'passed':
                    raise RuntimeError(f'Native replay baseline failed for {path}: {baseline}')
                baselines[path] = baseline['checks']
            for entry in candidates:
                filename = f"{entry['ordinal']}-{entry['id']}.php"
                source = directory / filename
                source.write_text(entry['source'], encoding='utf-8')
                try:
                    outcome = execute(ROOT, directory, entry['path'], filename, entry['source_sha256'])
                    validate_replay_count(outcome, baselines[entry['path']])
                finally:
                    source.unlink()
                results.append({'ordinal': entry['ordinal'], 'id': entry['id'], 'path': entry['path'], 'line': entry['line'],
                                'mutator': entry['mutator'], 'pest_status': entry['status'],
                                'source_sha256': entry['source_sha256'], **outcome})
                print(f"Native32 {entry['id']} {entry['path']}:{entry['line']} "
                      f"{entry['mutator']}: {outcome['status']}", flush=True)
    counts = {status: sum(r['status'] == status for r in results)
              for status in ('passed', 'mismatch', 'error', 'timeout')}
    args.output.write_text(json.dumps({'revision': report['revision'], 'shard': report['shard'],
                                      'baselines': baselines, 'counts': counts,
                                      'results': results}, indent=2) + '\n')
    print(f'Native32 replay: {len(results)} candidates; {counts}. Not included in Pest score.')


if __name__ == '__main__':
    main()
