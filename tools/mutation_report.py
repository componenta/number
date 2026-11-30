#!/usr/bin/env python3
"""Partition all source PHP files and enforce a complete global Pest mutation score."""
import argparse
import json
from pathlib import Path
import re
import sys
import subprocess


MINIMUM_SCORE = 90
ANSI = re.compile(r'\x1b\[[0-?]*[ -/]*[@-~]')
LABELS = ('tested', 'untested', 'uncovered', 'timeout', 'pending')


def partition(root, count):
    files = list(root.glob('src/**/*.php'))
    if not files or count < 1 or count > len(files):
        raise ValueError('Invalid shard count or empty source tree')
    paths = sorted((p.relative_to(root).as_posix(), p.stat().st_size) for p in files)
    groups = [[] for _ in range(count)]
    weights = [0] * count
    for path, size in sorted(paths, key=lambda item: (-item[1], item[0])):
        shard = min(range(count), key=lambda i: (weights[i], len(groups[i]), i))
        groups[shard].append(path)
        weights[shard] += size
    return [{'shard': i, 'paths': sorted(group)} for i, group in enumerate(groups)]


def parse_report(log):
    log = ANSI.sub('', log).replace('\r', '\n')
    generation = re.findall(r'^\s*(\d+) Mutations for (\d+) Files created\s*$', log, re.M)
    summaries = re.findall(r'^\s*Mutations:\s*([^\n]+)$', log, re.M)
    scores = re.findall(r'^\s*Score:\s*(\d+(?:\.\d+)?)%\s*$', log, re.M)
    if len(generation) != 1 or len(summaries) != 1 or len(scores) != 1:
        raise ValueError('Expected one complete mutation generation, summary and score')
    generated, files = map(int, generation[0])
    if generated <= 0 or files <= 0:
        raise ValueError('No mutations generated')
    counts = dict.fromkeys(LABELS, 0)
    seen = set()
    for field in summaries[0].split(','):
        match = re.fullmatch(r'\s*(\d+) (tested|untested|uncovered|timeout|pending)\s*', field)
        if match is None or match[2] in seen:
            raise ValueError('Invalid or duplicate mutation summary field')
        counts[match[2]] = int(match[1])
        seen.add(match[2])
    if 'tested' not in seen or sum(counts.values()) != generated or counts['pending']:
        raise ValueError('Incomplete mutation run')
    official = 100 * (counts['tested'] + counts['timeout']) / generated
    if abs(official - float(scores[0])) > 0.005000001:
        raise ValueError('Reported score does not match mutation counts')
    return {'generated': generated, 'files': files, **counts}


def collect(root, directory, count, revision):
    expected = partition(root, count)
    reports = sorted(directory.glob('*.json'))
    if len(reports) != count:
        raise ValueError('Missing or extra shard reports')
    by_shard = {}
    for path in reports:
        report = json.loads(path.read_text())
        shard = report['shard']
        if type(shard) is not int or shard not in range(count) or shard in by_shard:
            raise ValueError('Invalid or duplicate shard identity')
        if report['revision'] != revision or report['paths'] != expected[shard]['paths']:
            raise ValueError('Shard revision or source partition mismatch')
        if type(report['exit_code']) is not int or report['exit_code'] != 0:
            raise ValueError('Shard process failed')
        result = report['result']
        if any(type(result[key]) is not int or result[key] < 0 for key in ('generated', 'files', *LABELS)):
            raise ValueError('Invalid mutation counts')
        if not 0 < result['files'] <= len(expected[shard]['paths']) or result['generated'] <= 0:
            raise ValueError('Invalid generated mutation count')
        if sum(result[key] for key in LABELS) != result['generated'] or result['pending']:
            raise ValueError('Incomplete shard result')
        by_shard[shard] = result
    totals = {key: sum(result[key] for result in by_shard.values()) for key in ('generated', 'files', *LABELS)}
    return totals


def meets_threshold(totals):
    # Pest includes timed-out mutations in its official score. Retain its
    # exact definition, but report the actually killed fraction separately.
    return 100 * (totals['tested'] + totals['timeout']) >= MINIMUM_SCORE * totals['generated']


def run_shard(root, count, shard, revision, output):
    plan = partition(root, count)
    if shard not in range(count):
        raise ValueError('Invalid shard identity')
    group = plan[shard]
    command = ['php', 'vendor/bin/pest', '--mutate', '--everything', '--parallel',
               '--path=' + ','.join(group['paths'])]
    print('Mutation shard paths: ' + ', '.join(group['paths']), flush=True)
    log_path = output.with_suffix('.log')
    with log_path.open('w') as log, subprocess.Popen(
            command, cwd=root, stdout=subprocess.PIPE, stderr=subprocess.STDOUT,
            text=True, errors='replace') as process:
        for line in process.stdout:
            log.write(line)
            print(line, end='', flush=True)
        exit_code = process.wait()
    if exit_code != 0:
        raise ValueError(f'Mutation shard process failed: {exit_code}')
    result = parse_report(log_path.read_text())
    if result['files'] > len(group['paths']):
        raise ValueError('Mutation tool processed files outside the shard')
    output.write_text(json.dumps({**group, 'revision': revision,
        'exit_code': exit_code, 'result': result}, indent=2) + '\n')


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--root', type=Path, default=Path('.'))
    parser.add_argument('--count', type=int, default=4)
    sub = parser.add_subparsers(dest='command', required=True)
    sub.add_parser('plan')
    report = sub.add_parser('run')
    report.add_argument('--shard', type=int, required=True)
    report.add_argument('--revision', required=True)
    report.add_argument('--output', type=Path, required=True)
    aggregate = sub.add_parser('aggregate')
    aggregate.add_argument('--revision', required=True)
    aggregate.add_argument('--directory', type=Path, required=True)
    args = parser.parse_args()
    try:
        if args.command == 'plan':
            print(json.dumps({'include': partition(args.root, args.count)}, separators=(',', ':')))
            return 0
        if args.command == 'run':
            run_shard(args.root, args.count, args.shard, args.revision, args.output)
            return 0
        totals = collect(args.root, args.directory, args.count, args.revision)
        print(json.dumps(totals, indent=2))
        official = totals['tested'] + totals['timeout']
        print(f"Pest mutation score: {100 * official / totals['generated']:.2f}%")
        print(f"Explicitly killed (excluding timeouts): {100 * totals['tested'] / totals['generated']:.2f}%")
        if not meets_threshold(totals):
            print(f'Mutation score below {MINIMUM_SCORE}%', file=sys.stderr)
            return 1
        return 0
    except (OSError, ValueError, KeyError, TypeError) as error:
        print(f'Mutation report error: {error}', file=sys.stderr)
        return 1


if __name__ == '__main__':
    sys.exit(main())
