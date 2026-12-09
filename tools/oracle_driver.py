"""Require complete evidence from a JSON-fed numerical oracle subprocess."""
import json
import re
import subprocess


def verify_json_oracle(command, rows, summary, *, width=None, timeout=180):
    if not rows:
        raise RuntimeError('No numerical oracle cases generated')
    result = subprocess.run(command, input=json.dumps(rows), text=True,
                            capture_output=True, check=False, timeout=timeout)
    if result.returncode != 0:
        raise RuntimeError(f'Numerical oracle driver failed (exit={result.returncode}): '
                           f'{result.stderr[:1000]}{result.stdout[:1000]}')
    if result.stderr:
        raise RuntimeError(f'Unexpected numerical oracle diagnostics: {result.stderr[:1000]}')
    platform = '' if width is None else rf' \({width}-bit\)'
    pattern = rf'PHP \S+{platform}: (\d+) {re.escape(summary)}\n'
    match = re.fullmatch(pattern, result.stdout)
    if match is None or int(match.group(1)) != len(rows):
        raise RuntimeError(f'Incomplete numerical oracle verification: expected {len(rows)} checks, '
                           f'got {result.stdout[:1000]!r}')
    print(result.stdout, end='')
