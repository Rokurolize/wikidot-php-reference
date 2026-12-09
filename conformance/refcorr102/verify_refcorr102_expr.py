#!/usr/bin/env python3
"""Verify REFCORR102 #expr / #ifexpr live-parity pins (#129, #130, #131).

Pinned against saved live Wikidot batch page:
  - URL: https://sandbox-for-codex.wikidot.com/ad7-preproc-20261208-224833-d06a6b09
  - revision_no=0, revision_id=1548887079

Covers all 3 live-verified counterexamples plus nonregression controls:
  - #129: Ifexpr::evalBody() trims trailing spaces/tabs/newlines on condition
    (`[[#ifexpr 1\\n | T | F]]` -> `T`)
  - #130: ExprEvaluator::toRpn() does NOT insert implicit `*` between `)` and
    constants (`[[#expr (2)PI]]` -> stack error, matching `[[#expr 2PI]]`,
    while `[[#expr (2)3]]` -> `6`)
  - #131: ExprEvaluator::evalRpn() casts min()/max() return value to float
    (`[[#expr min(null, -1)]]` -> `0`, `[[#expr max(false, -1)]]` -> `-1`,
    while bare `[[#expr null]]` stays empty string `""`)
"""
import json
import subprocess
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]

CASES = [
    (
        'p01_129_ifexpr_trailing_newline',
        '[[#ifexpr 1\n | T | F]]',
        '<p>T</p>',
    ),
    (
        'p02_129_ifexpr_trailing_crlf',
        '[[#ifexpr 1\r\n | T | F]]',
        '<p>T</p>',
    ),
    (
        'p03_130_rparen_const_pi',
        '[[#expr (2)PI]]',
        '<p>run-time error: too many values in the stack</p>',
    ),
    (
        'p04_130_ctrl_num_const_pi',
        '[[#expr 2PI]]',
        '<p>run-time error: too many values in the stack</p>',
    ),
    (
        'p05_130_ctrl_rparen_num',
        '[[#expr (2)3]]',
        '<p>6</p>',
    ),
    (
        'p06_131_min_null_neg1',
        '[[#expr min(null, -1)]]',
        '<p>0</p>',
    ),
    (
        'p07_131_ctrl_max_false_neg1',
        '[[#expr max(false, -1)]]',
        '<p>-1</p>',
    ),
    (
        'p08_131_ctrl_bare_null',
        '[[#expr null]]',
        '',
    ),
    (
        'p09_131_ctrl_ad7_11_combined',
        'D: [[#expr min(null, -1)]] / E: [[#expr max(false, -1)]]',
        '<p>D: 0 / E: -1</p>',
    ),
    (
        'p10_130_ctrl_ad7_10_combined',
        'B: [[#expr 2PI]] / C: [[#expr (2)PI]]',
        '<p>B: run-time error: too many values in the stack / C: run-time error: too many values in the stack</p>',
    ),
]


def main() -> int:
    payload = ''.join(
        json.dumps({'id': cid, 'source': src}, ensure_ascii=False) + '\n'
        for cid, src, _ in CASES
    )
    proc = subprocess.run(
        ['php', str(ROOT / 'harness' / 'batch.php'), 'render'],
        input=payload,
        text=True,
        capture_output=True,
        cwd=ROOT,
        timeout=60,
    )
    if proc.returncode:
        sys.stderr.write(proc.stderr)
        return proc.returncode

    got = {}
    for line in proc.stdout.splitlines():
        if line.strip():
            row = json.loads(line)
            got[row['id']] = row.get('output', '').rstrip('\n')

    failures = []
    for cid, _, want in CASES:
        actual = got.get(cid)
        if actual != want:
            failures.append((cid, want, actual))

    print(f'REFCORR102 expr/ifexpr pins: {len(CASES) - len(failures)}/{len(CASES)} passed')
    for cid, want, actual in failures:
        print(f'  FAIL {cid}:\n    want: {want!r}\n    got:  {actual!r}')
    return 1 if failures else 0


if __name__ == '__main__':
    sys.exit(main())
