#!/usr/bin/env python3
"""Replay actual Pest width-dependent survivors on native linux/386 PHP.

Each candidate is executed in a fresh network-disabled container.
Mismatches, runtime failures and timeouts are reported separately.
None of these results changes the 64-bit Pest score or its 90% gate.
"""
import argparse
import json
from pathlib import Path
import subprocess
import tempfile
import uuid

from mutation_report import validate_manifest

IMAGE = 'php:8.4.28-cli-trixie'
ROOT = Path(__file__).resolve().parents[1]


def execute(root, directory, path, source=None):
    name = 'number-mutant-' + uuid.uuid4().hex
    command = ['docker', 'run', '--rm', '--name', name, '--platform', 'linux/386',
               '--network', 'none', '--memory', '256m', '--pids-limit', '64',
               '-v', f'{root}:/number:ro', '-v', f'{directory}:/mutants:ro',
               '-w', '/number', IMAGE, 'php']
    if source is not None:
        command += ['-d', f'auto_prepend_file=/mutants/{source}']
    command += ['/number/tools/verify_native_mutation.php', path]
    try:
        result = subprocess.run(command, capture_output=True, text=True, errors='replace', timeout=30)
    except subprocess.TimeoutExpired:
        subprocess.run(['docker', 'rm', '-f', name], capture_output=True, timeout=15, check=False)
        return {'status': 'timeout'}
    return classify_result(result)


def classify_result(result):
    if result.returncode in (125, 126, 127):
        raise RuntimeError(f'Docker replay failed: {result.stderr[:1000]}')
    try:
        payload = json.loads(result.stdout)
    except ValueError:
        payload = None
    if isinstance(payload, dict) and type(payload.get('checks')) is int:
        status = payload.get('status')
        if result.returncode == 0 and status == 'passed' and payload['checks'] > 0 and not result.stderr:
            return payload
        if result.returncode == 1 and status == 'mismatch' and payload['checks'] > 0 and not result.stderr:
            return payload
        if result.returncode == 2 and status == 'error':
            return payload
    # Warnings, crashes and malformed output must not count as a
    # mathematical mismatch. Preserve diagnostic context instead.
    return {'status': 'error', 'exit_code': result.returncode,
            'diagnostic': (result.stderr + result.stdout)[:800]}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--report', required=True, type=Path)
    parser.add_argument('--output', required=True, type=Path)
    args = parser.parse_args()
    report = json.loads(args.report.read_text())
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
                filename = entry['id'] + '.php'
                source = directory / filename
                source.write_text(entry['source'], encoding='utf-8')
                try:
                    outcome = execute(ROOT, directory, entry['path'], filename)
                finally:
                    source.unlink()
                results.append({'id': entry['id'], 'path': entry['path'], 'line': entry['line'],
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
