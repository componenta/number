#!/usr/bin/env python3
"""Partition all source PHP files and enforce a complete global Pest mutation score."""
import argparse
from collections import Counter
import hashlib
import math
import os
import json
from pathlib import Path
import re
import sys
import subprocess
import tempfile


MINIMUM_SCORE = 90
BALANCED_SHARD_COUNT = 8
ISOLATED_SHARD_PATHS = (
    'src/Internal/DecimalRounding.php',
    'src/Internal/UnsignedBinary.php',
    'src/Number.php',
)
DEFAULT_SHARD_COUNT = BALANCED_SHARD_COUNT + len(ISOLATED_SHARD_PATHS)
ANSI = re.compile(r'\x1b\[[0-?]*[ -/]*[@-~]')
LABELS = ('tested', 'untested', 'uncovered', 'timeout', 'pending')
SURVIVOR = re.compile(
    r'^[ \t]*(UNTESTED|UNCOVERED)[ \t]+(src/[^\n]+?\.php)[ \t]+>[ \t]+'
    r'Line[ \t]+([1-9]\d*):[ \t]+(\w+)[ \t]+-[ \t]+ID:[ \t]+([0-9a-f]{16})[ \t]*$',
    re.M,
)


def balance_groups(paths, count):
    groups = [[] for _ in range(count)]
    weights = [0] * count
    for path, size in sorted(paths, key=lambda item: (-item[1], item[0])):
        shard = min(range(count), key=lambda i: (weights[i], len(groups[i]), i))
        groups[shard].append(path)
        weights[shard] += size
    return groups


def partition(root, count):
    paths = [(p.relative_to(root).as_posix(), p.stat().st_size) for p in root.glob('src/**/*.php')]
    if not paths or count < 1 or count > len(paths):
        raise ValueError('Invalid shard count or empty source tree')

    isolated = set(ISOLATED_SHARD_PATHS)
    if count == DEFAULT_SHARD_COUNT and isolated <= {path for path, _ in paths}:
        # Preserve the existing assignments before moving the expensive files.
        groups = balance_groups(paths, BALANCED_SHARD_COUNT)
        groups = [[path for path in group if path not in isolated] for group in groups]
        if not all(groups):
            groups = balance_groups([(path, size) for path, size in paths if path not in isolated], BALANCED_SHARD_COUNT)
        groups.extend([path] for path in ISOLATED_SHARD_PATHS)
    else:
        groups = balance_groups(paths, count)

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


def parse_survivors(log):
    """Read each detailed untested/uncovered mutation from the Pest report."""
    log = ANSI.sub('', log).replace('\r', '\n')
    return [dict(status=status.lower(), path=path, line=int(line), mutator=mutator, id=identity)
            for status, path, line, mutator, identity in SURVIVOR.findall(log)]


def validate_survivors(result, survivors, paths):
    # Pest 4.0.1 prints individual entries for untested/uncovered mutations,
    # but not for tested or timed-out mutations. Verify every visible entry.
    if not isinstance(survivors, list):
        raise ValueError('Invalid survivor list')
    counts = dict(untested=0, uncovered=0)
    identities = {}
    for entry in survivors:
        if not isinstance(entry, dict) or set(entry) != {'status', 'path', 'line', 'mutator', 'id'}:
            raise ValueError('Invalid survivor entry')
        status, path, line, mutator, identity = (entry[key] for key in ('status', 'path', 'line', 'mutator', 'id'))
        if (status not in counts or path not in paths or type(line) is not int or line <= 0
                or not isinstance(mutator, str) or re.fullmatch(r'\w+', mutator) is None
                or not isinstance(identity, str) or re.fullmatch(r'[0-9a-f]{16}', identity) is None):
            raise ValueError('Invalid survivor identity or source path')
        identity_key = (path, mutator)
        if identity in identities and identities[identity] != identity_key:
            raise ValueError('Conflicting survivor identity')
        identities[identity] = identity_key
        counts[status] += 1
    if any(counts[key] != result[key] for key in counts):
        raise ValueError('Survivor details do not match mutation counts')
    return set(identities)



def load_replay_kernel_paths(path):
    paths = json.loads(path.read_text(encoding='utf-8'))
    if (not isinstance(paths, list) or not paths
            or any(not isinstance(p, str) or re.fullmatch(
                r'src/(?:[A-Za-z][A-Za-z0-9]*/)*[A-Za-z][A-Za-z0-9]*\.php', p) is None
                   for p in paths)
            or len(set(paths)) != len(paths)):
        raise ValueError('Invalid native replay path registry')
    return frozenset(paths)


REPLAY_KERNEL_PATHS = load_replay_kernel_paths(Path(__file__).with_name('native-replay-paths.json'))


# These exact, reviewed bodyless declarations and case-only enums contain
# no executable body.
# Never exclude them from the generator: zero is allowed only if Pest
# actually generates no mutations and the original source is unchanged.
EMPTY_DECLARATION_BLOBS = {
    'src/NativeResultMode.php': '7dd216e4774031a9ee7d05b4c755680b46844801',
    'src/Exception/InvalidNumberException.php': 'f22c6f9c9c9490a5a026f156d84a07b8ed6c4c5a',
    'src/Exception/NumberDivisionByZeroException.php': 'ca221b4409548e9837242e7b0be99843737e5488',
    'src/Exception/NumberDomainException.php': 'fb01cd08895f25c78679feab054ada9da3e2580a',
    'src/Exception/NumberExceptionInterface.php': 'e3116e507e0214020fadb1384707d0559972d496',
    'src/Exception/NumberOverflowException.php': '1e87be521a7a06da53f16ecbe034f68c48b53036',
    'src/Exception/NumberResourceLimitException.php': 'c0cdb19a46c43fbb478bdfcec09b0c4e5fda376a',
}


def mutation_file_counts(root, result, entries, paths):
    counts = dict.fromkeys(paths, 0)
    for entry in entries:
        counts[entry['path']] += 1
    if sum(count > 0 for count in counts.values()) != result['files']:
        raise ValueError('Mutation manifest file count differs from Pest generation')
    for path, count in counts.items():
        if count:
            continue
        source = (root / path).read_bytes()
        blob = hashlib.sha1(f'blob {len(source)}\0'.encode() + source).hexdigest()
        if EMPTY_DECLARATION_BLOBS.get(path) != blob:
            raise ValueError(f'No generated mutations for nonempty or changed source: {path}')
    return counts


def validate_manifest(root, result, manifest, paths, survivors):
    """Cross-check every actual Pest mutation, including killed and timed-out."""
    if not isinstance(manifest, dict) or set(manifest) != {
        'plugin_version', 'php_version', 'php_int_size', 'lock_sha256', 'entries', 'compile_failures', 'worker_failures',
    }:
        raise ValueError('Invalid mutation manifest')
    if not isinstance(manifest['plugin_version'], str) or not manifest['plugin_version']:
        raise ValueError('Missing mutation plugin version')
    if (not isinstance(manifest['php_version'], str) or not manifest['php_version']
            or type(manifest['php_int_size']) is not int or manifest['php_int_size'] != 8):
        raise ValueError('Invalid mutation PHP runtime')
    expected_lock = hashlib.sha256((root / 'composer.lock').read_bytes()).hexdigest()
    if manifest['lock_sha256'] != expected_lock:
        raise ValueError('Mutation dependency lock mismatch')
    entries = manifest['entries']
    if not isinstance(entries, list) or len(entries) != result['generated']:
        raise ValueError('Manifest size differs from generated mutation count')
    counts = dict.fromkeys(LABELS, 0)
    identities = {}
    observed_survivors = []
    expected_keys = {'ordinal', 'id', 'path', 'line', 'end_line', 'mutator', 'status', 'seconds', 'timeout_diff', 'source', 'source_sha256'}
    lines_by_path = {path: (root / path).read_text().splitlines() for path in paths}
    for ordinal, entry in enumerate(entries):
        if not isinstance(entry, dict) or set(entry) != expected_keys:
            raise ValueError('Invalid mutation manifest entry')
        identity, path, line, end, mutator, status, seconds = (
            entry[key] for key in ('id', 'path', 'line', 'end_line', 'mutator', 'status', 'seconds'))
        if (not isinstance(identity, str) or re.fullmatch(r'[0-9a-f]{16}', identity) is None
                or type(entry['ordinal']) is not int or entry['ordinal'] != ordinal or path not in paths
                or type(line) is not int or type(end) is not int or not 1 <= line <= end <= len(lines_by_path[path])
                or not isinstance(mutator, str) or re.fullmatch(r'\w+', mutator) is None
                or status not in counts or type(seconds) not in (int, float)
                or not math.isfinite(seconds) or seconds < 0):
            raise ValueError(f'Invalid manifest mutation entry: #{ordinal} {path}:{line}-{end} {mutator} {identity} {status} {seconds}')
        digest = entry['source_sha256']
        if not isinstance(digest, str) or re.fullmatch(r'[0-9a-f]{64}', digest) is None:
            raise ValueError(f'Invalid modified source digest: #{ordinal} {identity}')
        # Pest IDs depend on path, mutator and the entire changed source.
        # Removing either of two identical adjacent array entries, for
        # example, generates the same ID. Retain every counted occurrence,
        # but never accept conflicting content under a single ID.
        identity_key = (path, mutator, digest)
        if identity in identities and identities[identity] != identity_key:
            raise ValueError(f'Conflicting manifest mutation identity: #{ordinal} {identity}')
        identities[identity] = identity_key
        counts[status] += 1
        if (status == 'timeout' and not isinstance(entry['timeout_diff'], str)) or (status != 'timeout' and entry['timeout_diff'] is not None):
            raise ValueError('Invalid timeout mutation diff')
        if status in ('untested', 'uncovered'):
            observed_survivors.append({key: entry[key] for key in ('id', 'path', 'line', 'mutator', 'status')})
        # A width-dependent calculation can use a variable whose value
        # was selected elsewhere. Retain all surviving kernel mutations.
        expected_source = status != 'tested' and path in REPLAY_KERNEL_PATHS
        source = entry['source']
        if expected_source:
            if (not isinstance(source, str) or not source.startswith('<?php')
                    or digest != hashlib.sha256(source.encode()).hexdigest()):
                raise ValueError('Missing or corrupt kernel mutation source')
        elif source is not None:
            raise ValueError('Unexpected kernel mutation source')
    if any(counts[key] != result[key] for key in LABELS):
        raise ValueError('Manifest statuses differ from Pest summary')
    compile_failures = manifest['compile_failures']
    if not isinstance(compile_failures, list):
        raise ValueError('Invalid compiler rejection records')
    rejected_ordinals = set()
    for rejection in compile_failures:
        if not isinstance(rejection, dict) or set(rejection) != {'ordinal', 'source', 'diagnostic'}:
            raise ValueError('Invalid compiler rejection record')
        ordinal = rejection['ordinal']
        source = rejection['source']
        diagnostic = rejection['diagnostic']
        if (type(ordinal) is not int or not 0 <= ordinal < len(entries) or ordinal in rejected_ordinals
                or entries[ordinal]['status'] != 'tested' or not isinstance(source, str)
                or hashlib.sha256(source.encode()).hexdigest() != entries[ordinal]['source_sha256']
                or not isinstance(diagnostic, str) or 'Errors parsing ' not in diagnostic
                or re.search(r'^(?:PHP )?(?:Fatal|Parse) error:', diagnostic, re.MULTILINE) is None):
            raise ValueError('Invalid evidence of compiler rejection')
        rejected_ordinals.add(ordinal)
    worker_failures = manifest['worker_failures']
    if not isinstance(worker_failures, list):
        raise ValueError('Invalid mutation worker outcomes')
    for failure in worker_failures:
        if not isinstance(failure, dict) or set(failure) != {
            'ordinal', 'id', 'path', 'status', 'exit_code', 'result', 'output', 'error',
        }:
            raise ValueError('Invalid mutation worker outcome')
        ordinal = failure['ordinal']
        if (type(ordinal) is not int or not 0 <= ordinal < len(entries) or ordinal in rejected_ordinals
                or failure['status'] not in ('tested', 'untested')
                or any(failure[key] != entries[ordinal][key] for key in ('id', 'path', 'status'))
                or (failure['exit_code'] is not None and type(failure['exit_code']) is not int)
                or (failure['result'] is not None and not isinstance(failure['result'], dict))
                or not isinstance(failure['output'], str) or not isinstance(failure['error'], str)):
            raise ValueError('Mutation worker outcome does not match the manifest')
        rejected_ordinals.add(ordinal)
    def survivor_key(entry):
        return tuple(entry[k] for k in ('id', 'path', 'line', 'mutator', 'status'))
    if Counter(map(survivor_key, observed_survivors)) != Counter(map(survivor_key, survivors)):
        raise ValueError('Manifest survivors differ from Pest detailed report')
    mutation_file_counts(root, result, entries, paths)
    return set(identities)


def collect(root, directory, count, revision):
    expected = partition(root, count)
    reports = sorted(directory.glob('*.json'))
    if len(reports) != count:
        raise ValueError('Missing or extra shard reports')
    by_shard = {}
    seen_survivors = set()
    seen_mutations = set()
    toolchain = None
    file_counts = {}
    file_status_counts = {}
    compiler_rejections = Counter()
    unverified_detections = Counter()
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
        identities = validate_survivors(result, report['survivors'], expected[shard]['paths'])
        if seen_survivors & identities:
            raise ValueError('Duplicate survivor identity across shards')
        seen_survivors.update(identities)
        all_ids = validate_manifest(root, result, report['manifest'], expected[shard]['paths'], report['survivors'])
        manifest = report['manifest']
        current_toolchain = {key: manifest[key] for key in ('plugin_version', 'php_version', 'php_int_size', 'lock_sha256')}
        if toolchain is None:
            toolchain = current_toolchain
        elif toolchain != current_toolchain:
            raise ValueError('Mutation toolchain differs between shards')
        file_counts.update(mutation_file_counts(root, result, manifest['entries'], expected[shard]['paths']))
        for source in expected[shard]['paths']:
            file_status_counts[source] = dict.fromkeys(LABELS, 0)
        for entry in manifest['entries']:
            file_status_counts[entry['path']][entry['status']] += 1
        for rejection in manifest['compile_failures']:
            compiler_rejections[manifest['entries'][rejection['ordinal']]['path']] += 1
        for failure in manifest['worker_failures']:
            if failure['status'] == 'tested':
                unverified_detections[failure['path']] += 1
        if seen_mutations & all_ids:
            raise ValueError('Duplicate mutation identity across shards')
        seen_mutations.update(all_ids)
        by_shard[shard] = result
    totals = {key: sum(result[key] for result in by_shard.values()) for key in ('generated', 'files', *LABELS)}
    totals['distinct_ids'] = len(seen_mutations)
    totals['repeated_ids'] = totals['generated'] - totals['distinct_ids']
    totals['file_counts'] = dict(sorted(file_counts.items()))
    totals['file_status_counts'] = dict(sorted(file_status_counts.items()))
    totals['compiler_rejections'] = dict(sorted(compiler_rejections.items()))
    totals['unverified_detections'] = dict(sorted(unverified_detections.items()))
    totals['toolchain'] = toolchain
    return totals


def meets_threshold(totals):
    # Keep Pest's official metric for comparison with its own reports.
    return 100 * (totals['tested'] + totals['timeout']) >= MINIMUM_SCORE * totals['generated']


def verified_detections(totals):
    return (totals['tested'] - sum(totals.get('compiler_rejections', {}).values())
            - sum(totals.get('unverified_detections', {}).values()))


def meets_killed_threshold(totals):
    # Only actual test outcomes count toward the stricter score.
    return 100 * verified_detections(totals) >= MINIMUM_SCORE * totals['generated']


def run_shard(root, count, shard, revision, output):
    plan = partition(root, count)
    if shard not in range(count):
        raise ValueError('Invalid shard identity')
    group = plan[shard]
    manifest_path = output.with_suffix('.manifest')
    manifest_path.unlink(missing_ok=True)
    capture = (root / 'tools/capture_mutation_manifest.php').resolve()
    env = {**os.environ, 'XDEBUG_MODE': 'coverage', 'NUMBER_MUTATION_MANIFEST': str(manifest_path.resolve())}
    # Mutation workers must not write a shared PHPUnit result history.
    command = ['php', '-d', f'auto_prepend_file={capture}', 'vendor/bin/pest', '--do-not-cache-result', '--mutate', '--everything']
    # Run the unsigned binary kernel in series. Pest Mutate 4.0.1 forwards
    # --processes to its PHPUnit child, where the option causes a false kill.
    if 'src/Internal/UnsignedBinary.php' not in group['paths']:
        command.append('--parallel')
    command.append('--path=' + ','.join(group['paths']))
    print('Mutation shard paths: ' + ', '.join(group['paths']), flush=True)
    log_path = output.with_suffix('.log')
    with log_path.open('w') as log, subprocess.Popen(
            command, cwd=root, env=env, stdout=subprocess.PIPE, stderr=subprocess.STDOUT,
            text=True, errors='replace') as process:
        for line in process.stdout:
            log.write(line)
            print(line, end='', flush=True)
        exit_code = process.wait()
    if exit_code != 0:
        raise ValueError(f'Mutation shard process failed: {exit_code}')
    log = log_path.read_text()
    result = parse_report(log)
    if result['files'] > len(group['paths']):
        raise ValueError('Mutation tool processed files outside the shard')
    survivors = parse_survivors(log)
    validate_survivors(result, survivors, group['paths'])
    manifest = json.loads(manifest_path.read_text())
    identities = validate_manifest(root, result, manifest, group['paths'], survivors)
    for path, count in mutation_file_counts(root, result, manifest['entries'], group['paths']).items():
        print(f'Mutation count {path}: {count}', flush=True)
    print(f"Mutation occurrences: {result['generated']}; distinct Pest IDs: {len(identities)}; "
          f"repeated IDs: {result['generated'] - len(identities)}", flush=True)
    timeouts = [e for e in manifest['entries'] if e['status'] == 'timeout']
    print('Timeout mutations by file and exact identity:', flush=True)
    for entry in sorted(timeouts, key=lambda e: (e['path'], e['line'], e['id'])):
        print(f"  {entry['path']}:{entry['line']} {entry['mutator']} "
              f"{entry['id']} occurrence {entry['ordinal']} ({entry['seconds']:.3f}s)", flush=True)
        print(entry['timeout_diff'], flush=True)
    output.write_text(json.dumps({**group, 'revision': revision,
        'exit_code': exit_code, 'result': result, 'survivors': survivors,
        'manifest': manifest}, indent=2) + '\n')
    manifest_path.unlink()


def snapshot(root):
    """Fingerprint local source, tests, scripts, fixtures and dependency lock."""
    digest = hashlib.sha256()
    paths = [root / name for name in ('composer.json', 'composer.lock', 'phpunit.xml')]
    for directory in ('src', 'tests', 'tools'):
        paths.extend(p for p in (root / directory).rglob('*')
                     if p.is_file() and p.suffix in ('.php', '.json', '.py', '.mjs'))
    for path in sorted(paths):
        relative = path.relative_to(root).as_posix().encode()
        digest.update(len(relative).to_bytes(4, 'big'))
        digest.update(relative)
        digest.update(hashlib.sha256(path.read_bytes()).digest())
    return digest.hexdigest()


def run_local(root, count):
    """Use exactly the same validated shard manifests and gates as CI."""
    root = root.resolve()
    revision = 'local-' + snapshot(root)
    directory = Path(tempfile.mkdtemp(prefix='number-mutation-'))
    print(f'Local mutation reports: {directory}', flush=True)
    for shard in partition(root, count):
        index = shard['shard']
        run_shard(root, count, index, revision, directory / f'mutation-{index}.json')
        if revision != 'local-' + snapshot(root):
            raise ValueError('Local inputs changed during mutation testing; rerun against a stable tree')
    return collect(root, directory, count, revision)


def report_totals(totals):
    print(json.dumps(totals, indent=2))
    rejections = totals.get('compiler_rejections', {})
    unverified = totals.get('unverified_detections', {})
    print('Per-file scores from executed tests:')
    for path, counts in totals['file_status_counts'].items():
        generated = sum(counts.values())
        rejected = rejections.get(path, 0)
        unknown = unverified.get(path, 0)
        killed = counts['tested'] - rejected - unknown
        score = f"{100 * killed / generated:.2f}%" if generated else 'n/a'
        print(f"  {path}: {score} ({killed}/{generated}; "
              f"{counts['untested']} untested, {counts['uncovered']} uncovered, {counts['timeout']} timeout, "
              f"{rejected} compiler rejections, {unknown} unverified detections)")
    official = totals['tested'] + totals['timeout']
    print(f"Pest mutation score: {100 * official / totals['generated']:.2f}%")
    killed = verified_detections(totals)
    print(f"Explicitly killed by tests: {100 * killed / totals['generated']:.2f}%")
    official_pass = meets_threshold(totals)
    killed_pass = meets_killed_threshold(totals)
    if not official_pass:
        print(f'Pest mutation score below {MINIMUM_SCORE}%', file=sys.stderr)
    if not killed_pass:
        print(f'Explicitly killed by tests below {MINIMUM_SCORE}%', file=sys.stderr)
    return 0 if official_pass and killed_pass else 1


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--root', type=Path, default=Path('.'))
    parser.add_argument('--count', type=int, default=DEFAULT_SHARD_COUNT)
    sub = parser.add_subparsers(dest='command', required=True)
    sub.add_parser('plan')
    sub.add_parser('local')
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
        if args.command == 'local':
            return report_totals(run_local(args.root, args.count))
        return report_totals(collect(args.root, args.directory, args.count, args.revision))
    except (OSError, ValueError, KeyError, TypeError) as error:
        print(f'Mutation report error: {error}', file=sys.stderr)
        return 1


if __name__ == '__main__':
    sys.exit(main())
