#!/usr/bin/env python3
"""Verify REFCORR114: final snapshot-128 bank bug fix (Span_ native list join,
refcorr108::ak-016) and nonregression guards for the 9 previously audited AO1
bank cases (Size, Anchor, Url, Span_ standalone/nested).

Zero live Wikidot HTTP calls. All assertions are grounded in frozen saved-page
captures already in the repository:
  - FIXED — Span.php (`refcorr108::ak-016`):
      `ak-wave-master-clean-20261209-031720-3f42f440` (rev 1548889764) proves
      `* [[span_]]x[[/span]]\n* m` renders `<ul>\n<li><span>x</span>* m</li>\n</ul>`.
      Removed the synthetic `[*#]+ ` branch from `Span::replaceScoredSpanEarly()`
      while keeping Deflist (`: `) newline preservation (REFCORR102 p19) and
      REFCORR97 trailing-space preservation intact.
  - AUDITED NON-BUGS (9 of 10 AO1 cases — guarded against regression):
      1. Size.php (`s8_malformed_nl_inside_valid`, `s9_valid_leading_nl`,
         `s10_valid_trailing_nl`): already audited in REFCORR96 (#2570) and
         REFCORR97 (#2619) as batch-page cross-case contamination on
         `ftml-gem-f5-center-size-20261208-041327-4242d728`; isolated saved
         live pages in REFCORR94 (#2448) prove live accepts leading/trailing
         newlines in `[[size ...]]`.
      2. Anchor.php (`refcorr94::i2458-anchor-one-close`,
         `refcorr94::i2458-anchor-space-one-close`): already superseded in
         REFCORR96 (#2568) by standalone single-case saved live pages proving
         unclosed inner `[[a...]]` stays literal inside the outer `<a>`.
      3. Url.php (`refcorr80::t5-0699`, `refcorr80::t5-0702`): already audited
         in REFCORR98 and REFCORR106 (Cluster #7); `refcorr80/captures.json`
         records `target_attribute_observed: false` and `verify_refcorr80.py`
         pins `target="_blank"`.
      4. Span.php (`2299_nested_span_underscore`,
         `2299_span_underscore_single_ctrl`): already audited in REFCORR98
         (W9 [13]) as batch-page `[[div]]` corruption on
         `ftml-g8-div-span-table-20261208-051455-8a2cc95f`; standalone
         `[[span_]]` without `<p>` is pinned by REFCORR90, REFCORR95, and
         REFCORR102.
"""
import json
import subprocess
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]

CASES = [
    # Fixed: Span_ on native list lines consumes trailing newline (refcorr108::ak-016)
    (
        'ak016_bullet_scored_span_joins_next',
        '* [[span_]]x[[/span]]\n* m',
        '<ul>\n<li><span>x</span>* m</li>\n</ul>',
    ),
    (
        'ak016_numbered_scored_span_joins_next',
        '# [[span_]]x[[/span]]\n# m',
        '<ol>\n<li><span>x</span># m</li>\n</ol>',
    ),
    # Negative controls for ak-016
    (
        'ak016_ctrl_bullet_trail_space',
        '* [[span_]]x[[/span]] \n* m',
        '<ul>\n<li><span>x</span></li>\n<li>m</li>\n</ul>',
    ),
    # REFCORR302 (#880) addendum: superseded synthetic pin; live Account B
    # capture `conformance/refcorr302/captures.json` proves `* [[span_]]x[[/span]]`
    # at standalone EOF collapses the trailing newline and stays `* <span>x</span>`.
    (
        'ak016_ctrl_bullet_eof',
        '* [[span_]]x[[/span]]',
        '* <span>x</span>',
    ),
    # REFCORR410: the standalone live page wpr-bh-arch2-b01 ends in an empty list. The earlier pin came from a page that held many cases.
    (
        'ak036_ctrl_bq_ol_span_underscore',
        '> # [[span_]]x[[/span]]',
        '<blockquote>\n<ol>\n<li><span>x</span></li>\n</ol>\n</blockquote>\n<ul>',
    ),
    # REFCORR215 (#521) addendum: superseded synthetic pin; live Account B
    # capture `conformance/refcorr215/captures.json::i521-min-deflist-two-items`
    # (`w90-s2-01`) proves live collapses the trailing newline into `<dd>`.
    (
        'ak016_ctrl_deflist_two_items',
        ': [[span_ class="x"]]t1[[/span]] : [[span_ class="y"]]d1[[/span]]\n: t2 : d2',
        '<dl>\n<dt><span class="x">t1</span></dt>\n<dd><span class="y">d1</span>: t2 : d2</dd>\n</dl>',
    ),
    # Audited non-bug guards (9 AO1 cases)
    (
        'guard_size_leading_nl',
        '[[size \n2em]]x[[/size]]',
        '<p><span style="font-size:2em;">x</span></p>',
    ),
    (
        'guard_size_trailing_nl',
        '[[size 2em\n]]x[[/size]]',
        '<p><span style="font-size:2em;">x</span></p>',
    ),
    (
        'guard_size_mid_nl_nested',
        '[[size 120%]]a [[size 2\nem]]b[[/size]] c[[/size]]',
        '<p><span style="font-size:120%;">a [[size 2<br />\nem]]b[[/size]] c</span></p>',
    ),
    (
        'guard_anchor_one_close',
        '[[a href="/A"]]x[[a href="/B"]]y[[/a]]',
        '<p><a href="/A">x[[a href=&quot;/B&quot;]]y</a></p>',
    ),
    (
        'guard_anchor_space_one_close',
        '[[a href="/A"]]x [[a href="/B"]]y[[/a]]',
        '<p><a href="/A">x [[a href=&quot;/B&quot;]]y</a></p>',
    ),
    (
        'guard_url_unmatched_star_0699',
        '[*http://ab|\\c]',
        '<p>[<a href="http://ab|/c" target="_blank">http://ab|\\c</a>]</p>',
    ),
    (
        'guard_url_unmatched_star_0702',
        '[*http://ab|\\c\xa0label]',
        '<p>[<a href="http://ab|/c%C2%A0label" target="_blank">http://ab|\\c&nbsp;label</a>]</p>',
    ),
    (
        'guard_span_underscore_nested',
        '[[span_]][[span_]]leaf[[/span]][[/span]]',
        '<span><span>leaf</span></span>',
    ),
    (
        'guard_span_underscore_single',
        '[[span_]]leaf[[/span]]',
        '<span>leaf</span>',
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
    if proc.returncode != 0:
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

    print(f'REFCORR114 final bank bugs: {len(CASES) - len(failures)}/{len(CASES)} passed')
    for cid, want, actual in failures:
        print(f'  FAIL {cid}:\n    want: {want!r}\n    got:  {actual!r}')
    return 1 if failures else 0


if __name__ == '__main__':
    sys.exit(main())
