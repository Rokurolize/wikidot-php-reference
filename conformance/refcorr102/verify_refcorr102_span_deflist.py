#!/usr/bin/env python3
"""Verify REFCORR102 scored [[span_]] + Deflist/Blockquote boundary pins (Rokurolize/wikidot-php-reference#122).

Pinned against saved live Wikidot batch page:
  - URL: https://sandbox-for-codex.wikidot.com/ad8-inline-block-20261208-223710-0f0f7a6e
  - page_id=1470240414, revision_no=0, revision_id=1548887009
  - case-p19, saved_source_matches=true, all_cases_found=true, all_cases_stable=true

Covers #122 failure modes and REFCORR95/REFCORR97 nonregression controls:
  - p19 full live reproducer (table + tableadv + blockquote + deflist with [[span_]])
  - standalone deflist line ending in [[span_]] at EOF
  - deflist line ending in [[span_]] followed by a second deflist item
  - deflist line ending in [[span_]] followed by blank line + paragraph
  - blockquote with [[span_]] followed by blank line + deflist
  - native bullet list item ending in [[span_]] (EOF and multi-item)
  - controls: [[div]]\n[[span_]]100[[/span]]\n[[/div]], [[span_]]100[[/span]]\n= H =\ntext,
    standalone [[span_]]100[[/span]], and trailing-space [[span_]]x[[/span]] \nq
"""
import json
import subprocess
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]

CASES = [
    # REFCORR215 (#521) addendum: standalone live Account B captures `w90-s2-15`
    # (`p19_full_live_case`) and `w90-s2-05` (`p19_deflist_eof`), both with
    # `saved_source_matches=True`, prove that at standalone EOF (without a batch
    # wrapper marker after the deflist line), scored `[[span_]]` collapses the
    # Prefilter trailing newline so Deflist does not match and `: <span...>`
    # renders literally without `<dl>`.
    (
        'p19_full_live_case',
        (
            '|| [[span_ class="x"]]cell[[/span]] ||\n\n'
            '[[table]][[row]][[cell]][[span_ class="x"]]adv[[/span]][[/cell]][[/row]][[/table]]\n\n'
            '> [[span_ class="x"]]quote[[/span]]\n\n'
            ': [[span_ class="x"]]term[[/span]] : [[span_ class="y"]]def[[/span]]'
        ),
        (
            '<table class="wiki-content-table">\n<tr>\n<td><span class="x">cell</span></td>\n</tr>\n</table>\n<table>\n<tr>\n<td><span class="x">adv</span></td>\n</tr>\n</table>\n<blockquote><span class="x">quote</span></blockquote>\n: <span class="x">term</span> : <span class="y">def</span>'
        ),
    ),
    (
        'p19_deflist_eof',
        ': [[span_ class="x"]]term[[/span]] : [[span_ class="y"]]def[[/span]]',
        ': <span class="x">term</span> : <span class="y">def</span>',
    ),
    # REFCORR215 (#521) addendum: `p19_deflist_two_items` and `p19_deflist_then_para`
    # were synthetic extrapolations (not present on live page p19_full_live_case)
    # and are superseded by live Account B captures in `conformance/refcorr215/captures.json`
    # (`w90-s2-01` and `w90-s2-02`, `saved_source_matches=True`), which prove live
    # collapses trailing \n / \n\n after scored `[[span_]]` on `: ` Deflist lines.
    (
        'p19_deflist_two_items',
        ': [[span_ class="x"]]t1[[/span]] : [[span_ class="y"]]d1[[/span]]\n: t2 : d2',
        '<dl>\n<dt><span class="x">t1</span></dt>\n<dd><span class="y">d1</span>: t2 : d2</dd>\n</dl>',
    ),
    (
        'p19_deflist_then_para',
        ': [[span_ class="x"]]t1[[/span]] : [[span_ class="y"]]d1[[/span]]\n\nafter',
        '<dl>\n<dt><span class="x">t1</span></dt>\n<dd><span class="y">d1</span>after</dd>\n</dl>',
    ),
    (
        'p19_bq_then_deflist',
        '> [[span_ class="x"]]quote[[/span]]\n\n: term : def',
        '<blockquote><span class="x">quote</span></blockquote>\n<dl>\n<dt>term</dt>\n<dd>def</dd>\n</dl>',
    ),
    # REFCORR302 (#880) addendum: `p19_bullet_eof` was a synthetic extrapolation
    # and is superseded by live Account B capture `conformance/refcorr302/captures.json::rc302-14`
    # (`w193-rc302-14`, `saved_source_matches=True`), which proves live collapses
    # the trailing EOF newline after scored `[[span_]]` on `* ` / `# ` list lines.
    (
        'p19_bullet_eof',
        '* [[span_]]x[[/span]]',
        '* <span>x</span>',
    ),
    # REFCORR114 addendum: `p19_bullet_two_items` was a synthetic extrapolation
    # (not present on live page ad8-inline-block-20261208-223710-0f0f7a6e) and
    # is superseded by clean live capture `conformance/refcorr108/captures.json::ak-016`
    # (`ak-wave-master-clean-20261209-031720-3f42f440`, rev 1548889764), which
    # proves live consumes the trailing newline after scored `[[span_]]` on
    # native list lines (`* [[span_]]x[[/span]]\n* m` -> `<ul>\n<li><span>x</span>* m</li>\n</ul>`).
    (
        'p19_bullet_two_items',
        '* [[span_]]x[[/span]]\n* y',
        '<ul>\n<li><span>x</span>* y</li>\n</ul>',
    ),
    (
        'ctrl_refcorr95_div_inline',
        '[[div]]\n[[span_]]100[[/span]]\n[[/div]]',
        '<p>[[div]]<span>100</span>[[/div]]</p>',
    ),
    (
        'ctrl_refcorr95_center_inline',
        '[[span_]]100[[/span]]\n= H =\ntext',
        '<p><span>100</span>= H =<br />\ntext</p>',
    ),
    (
        'ctrl_standalone_scored_span',
        '[[span_]]100[[/span]]',
        '<span>100</span>',
    ),
    (
        'ctrl_refcorr97_trail_space',
        'p\n[[span_]]x[[/span]] \nq',
        '<p>p<span>x</span><br />\nq</p>',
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

    print(f'REFCORR102 span/deflist pins: {len(CASES) - len(failures)}/{len(CASES)} passed')
    for cid, want, actual in failures:
        print(f'  FAIL {cid}:\n    want: {want!r}\n    got:  {actual!r}')
    return 1 if failures else 0


if __name__ == '__main__':
    sys.exit(main())
