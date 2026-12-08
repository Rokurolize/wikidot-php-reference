#!/usr/bin/env python3
"""Verify REFCORR101 definition-list block-in-term pins (Rokurolize/wikidot-php-reference#94).

Pinned against saved live Wikidot batch page:
  - URL: https://sandbox-for-codex.wikidot.com/ftml-mw01-t4-deflist-20261208-144832-73a3bf48
  - page_id=1470239009, revision_no=0, revision_id=1548882357 (double-fetch stable)

Covers all 3 live-verified reproducers + 2 controls from issue #94:
  - Multi-line explicit [[ul]] in definition-list term position -> <dd><ul>...</ul></dd>
  - Single-line explicit [[ul]] in definition-list term position -> <dd><ul>...</ul></dd>
  - Multi-line explicit [[ol]] in definition-list term position -> <dd><ol>...</ol></dd>
  - Plain-term control (: term : def) -> unchanged <dt>
  - Inline-term control (: **bold** term : def) -> unchanged <dt>
"""
import json
import subprocess
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]

CASES = [
    (
        'p01_ul_multiline_term',
        ': [[ul]]\n[[li]]a[[/li]]\n[[/ul]] : def',
        '<dl>\n<dd>\n<ul>\n<li>a</li>\n</ul>\n</dd>\n<dd>def</dd>\n</dl>',
    ),
    (
        'p02_ul_singleline_term',
        ': [[ul]]a[[/ul]] : def',
        '<dl>\n<dd>\n<ul>\n<li style="list-style: none">a</li>\n</ul>\n</dd>\n<dd>def</dd>\n</dl>',
    ),
    (
        'p03_ol_multiline_term',
        ': [[ol]]\n[[li]]a[[/li]]\n[[/ol]] : def',
        '<dl>\n<dd>\n<ol>\n<li>a</li>\n</ol>\n</dd>\n<dd>def</dd>\n</dl>',
    ),
    (
        'c01_plain_term_control',
        ': term : def',
        '<dl>\n<dt>term</dt>\n<dd>def</dd>\n</dl>',
    ),
    (
        'c02_inline_bold_term_control',
        ': **bold** term : def',
        '<dl>\n<dt><strong>bold</strong> term</dt>\n<dd>def</dd>\n</dl>',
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

    print(f'REFCORR101 deflist #94 pins: {len(CASES) - len(failures)}/{len(CASES)} passed')
    for cid, want, actual in failures:
        print(f'  FAIL {cid}:\n    want: {want!r}\n    got:  {actual!r}')
    return 1 if failures else 0


if __name__ == '__main__':
    sys.exit(main())
