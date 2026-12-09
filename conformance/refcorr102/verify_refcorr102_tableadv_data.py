#!/usr/bin/env python3
"""Verify REFCORR102 Tableadv empty data-*="" preservation & unified normalizer pins (#121).

Pinned against saved live Wikidot batch page:
  - URL: https://sandbox-for-codex.wikidot.com/ad8-inline-block-20261208-223710-0f0f7a6e
  - revision_no=0, revision_id=1548887009, case-p09, double-fetched stable=true

Covers:
  - Exact live-verified case-p09 reproducer from Rokurolize/wikidot-php-reference#121
  - Empty data-*="" preserved across [[table]], [[row]], [[hcell]], and [[cell]]
  - Empty standard attributes (class="", id="", style="", role="", type="") still dropped
  - Uppercase data-Foo="" lowercased to data-foo="" while preserving empty value
  - colspan="0" / rowspan="0" / empty colspan="" still dropped on [[cell]]
  - Quirk preservation across unified WikidotAttrNormalizer callers:
    Tableadv/ExplicitList strip ESC+DEL, while Span keeps ESC+DEL
"""
import json
import subprocess
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]

CASES = [
    (
        'p01_issue121_live_witness',
        '[[table class="t1" class="t2" id=" u-tbl" align="center" aria-label="t" data-Foo="bar" title="tip" onclick="x"]]\n'
        '[[row class="r1" id="u-r1"]]\n'
        '[[hcell scope="col" headers="h1" data-h="1"]]H[[/hcell]]\n'
        '[[cell class="c1" align="right" data-empty=""]]C[[/cell]]\n'
        '[[/row]]\n'
        '[[/table]]',
        '<table id="u- u-tbl" class="t2" data-foo="bar">\n'
        '<tr id="u-r1" class="r1">\n'
        '<th data-h="1">H</th>\n'
        '<td class="c1" data-empty="">C</td>\n'
        '</tr>\n'
        '</table>',
    ),
    (
        'p02_empty_data_all_tableadv_owners',
        '[[table class="" id="" style="" data-T=""]]\n'
        '[[row class="" data-R=""]]\n'
        '[[hcell role="" data-H=""]]H[[/hcell]]\n'
        '[[cell type="" colspan="" rowspan="0" data-C=""]]C[[/cell]]\n'
        '[[/row]]\n'
        '[[/table]]',
        '<table data-t="">\n'
        '<tr data-r="">\n'
        '<th data-h="">H</th>\n'
        '<td data-c="">C</td>\n'
        '</tr>\n'
        '</table>',
    ),
    (
        'p03_tableadv_strips_esc_and_del',
        '[[table]]\n[[row]]\n[[cell class="a\x1bb\x7fc" id="\x01 foo" data-v="\x1b\x7f"]]X[[/cell]]\n[[/row]]\n[[/table]]',
        '<table>\n<tr>\n<td id="u- foo" class="abc" data-v="">X</td>\n</tr>\n</table>',
    ),
    (
        'p04_explist_unified_normalizer_quirks',
        '[[ul id=" u-list" class="a\x1bb\x7fc" data-Empty=""]]\n[[li class="" data-Item="x\x7fy"]]A[[/li]]\n[[/ul]]',
        '<ul id="u-list" class="abc" data-empty="">\n<li data-item="xy">A</li>\n</ul>\n<br />',
    ),
    (
        'p05_span_keeps_esc_and_del_control',
        '[[span class="a\x1bb\x7fc" data-empty=""]]S[[/span]]',
        '<p><span class="a\x1bb\x7fc" data-empty="">S</span></p>',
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

    print(f'REFCORR102 tableadv data-* pins: {len(CASES) - len(failures)}/{len(CASES)} passed')
    for cid, want, actual in failures:
        print(f'  FAIL {cid}:\n    want: {want!r}\n    got:  {actual!r}')
    return 1 if failures else 0


if __name__ == '__main__':
    sys.exit(main())
