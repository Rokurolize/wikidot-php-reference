#!/usr/bin/env python3
"""Verify REFCORR100 explicit-list trailing loose text pins (Rokurolize/ftml#2624).

Pinned against saved live Wikidot batch page:
  - URL: https://sandbox-for-codex.wikidot.com/ab1-explist-tail-20261208-215653-24f85b69
  - page_id=1470240290, revision_no=0, revision_id=1548886617
  - saved_source_matches=true, all_cases_found=true, all_cases_stable=true

Covers all 10 live-verified trailing loose text shapes after final [[/li]]:
  - y5's exact lst_09 reproducer ([[ol]]/[[li]] attrs + newline-separated tail)
  - REFCORR86 superseded control-loose-after-last-item ([[ul]] + newline-separated tail)
  - Same-line trailing text (with and without leading space)
  - Multi-line trailing text (converted via Newline to <br />)
  - Blank-line-separated trailing text (leading blank lines stripped)
  - Multi-item list trailing text (appends to last <li>)
  - Scored [[ul_]] trailing text (no root <br /> terminator)
  - Nested list + trailing text after nested list (tail placed after nested </ul>)
  - Empty [[li]][[/li]] + trailing text (item survives with tail)
"""
import json
import subprocess
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]

CASES = [
    (
        'p01_lst09_y5',
        '[[ol type="a" start="3" class="c"]]\n[[li value="5"]]A[[/li]]\nloose tail\n[[/ol]]',
        '<ol class="c" type="a">\n<li>Aloose tail</li>\n</ol>\n<br />',
    ),
    (
        'p02_refcorr86_ctrl_tail',
        '[[ul]]\n[[li]]a[[/li]]\ntail\n[[/ul]]',
        '<ul>\n<li>atail</li>\n</ul>\n<br />',
    ),
    (
        'p03_sameline_tail',
        '[[ul]]\n[[li]]a[[/li]]tail[[/ul]]',
        '<ul>\n<li>atail</li>\n</ul>\n<br />',
    ),
    (
        'p04_sameline_space_tail',
        '[[ul]]\n[[li]]a[[/li]] tail\n[[/ul]]',
        '<ul>\n<li>a tail</li>\n</ul>\n<br />',
    ),
    (
        'p05_multiline_tail',
        '[[ul]]\n[[li]]a[[/li]]\ntail1\ntail2\n[[/ul]]',
        '<ul>\n<li>atail1<br />\ntail2</li>\n</ul>\n<br />',
    ),
    (
        'p06_blankline_tail',
        '[[ul]]\n[[li]]a[[/li]]\n\ntail\n[[/ul]]',
        '<ul>\n<li>atail</li>\n</ul>\n<br />',
    ),
    (
        'p07_two_items_tail',
        '[[ul]]\n[[li]]a[[/li]]\n[[li]]b[[/li]]\ntail\n[[/ul]]',
        '<ul>\n<li>a</li>\n<li>btail</li>\n</ul>\n<br />',
    ),
    (
        'p08_scored_ul_tail',
        '[[ul_]]\n[[li]]a[[/li]]\ntail\n[[/ul]]',
        '<ul>\n<li>atail</li>\n</ul>',
    ),
    (
        'p09_nested_list_and_tail',
        '[[ul]]\n[[li]]a[[/li]]\n[[ul]]\n[[li]]b[[/li]]\n[[/ul]]\ntail\n[[/ul]]',
        '<ul>\n<li>a\n<ul>\n<li>b</li>\n</ul>\ntail</li>\n</ul>\n<br />',
    ),
    (
        'p10_empty_li_with_tail',
        '[[ul]]\n[[li]][[/li]]\ntail\n[[/ul]]',
        '<ul>\n<li>tail</li>\n</ul>\n<br />',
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

    print(f'REFCORR100 explist pins: {len(CASES) - len(failures)}/{len(CASES)} passed')
    for cid, want, actual in failures:
        print(f'  FAIL {cid}:\n    want: {want!r}\n    got:  {actual!r}')
    return 1 if failures else 0


if __name__ == '__main__':
    sys.exit(main())
