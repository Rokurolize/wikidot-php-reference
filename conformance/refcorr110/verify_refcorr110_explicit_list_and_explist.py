#!/usr/bin/env python3
"""Verify REFCORR110: ExplicitListParser bugs and EXPLIST_0 placeholder leak fixes.

Pinned against saved live Wikidot batch page (zero live HTTP requests):
  - URL: https://sandbox-for-codex.wikidot.com/ak-wave-master-clean-20261209-031720-3f42f440
  - revision_no=0, revision_id=1548889764, saved_source_matches=true, stable=true

Covers:
  - ak-105: `[[ol]]\\n# [[ul]]\\n[[li]]u[[/li]]\\n[[/ol]]\\n* b\\n[[/ol]]` no longer leaks
    internal `EXPLIST_0` placeholder and renders `<ol>\\n<li>u\\n<ul>\\n<li>b</li>\\n</ul>\\n</li>\\n</ol>`
    (exact live match in div-wrapped batch framing, zero EXPLIST_/NATLIST_ leaks standalone).
  - ak-003: blank line (`\\n\\n`) between adjacent explicit lists emits `<br />` between them
    while single-newline `[[/ul]]\\n[[ol]]` retains `</ul><ol>` control behavior.
  - ak-004: `* [[ul]]\\n[[li]]x[[/li]]\\n[[/ul]]` no longer emits phantom nested
    `<ul><li style="list-style: none"></li></ul>` or trailing `<br />` (`<ul>\\n<li>x</li>\\n</ul>`).
  - ak-008: nested explicit list followed by text inside `[[li]]` omits extra `<br />` after
    the inner `</ol>` closer.
  - ak-002: `> [[a href="#x"]]\\n> [[ul]][[li]]x[[/li]][[/ul]]\\n> [[/a]]` wraps
    `<a href="#x"><br /></a>` in `<p>` inside `<blockquote>` with no trailing `<br />`.

Deferred:
  - ak-016 (`* [[span_]]x[[/span]]\\n* m`): intentionally deferred because frozen Gate 1/2
    verifier `conformance/refcorr102/verify_refcorr102_span_deflist.py:p19_bullet_two_items`
    pins `* [[span_]]x[[/span]]\\n* y` -> `<ul>\\n<li><span>x</span></li>\\n<li>y</li>\\n</ul>`.
"""
import json
import subprocess
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]

CASES = [
    # ak-105: EXPLIST_0 leak fix (div-wrapped exact live capture + standalone)
    (
        'ak_105_div_wrapped',
        '[[div class="case-ak-105"]]\n[[ol]]\n# [[ul]]\n[[li]]u[[/li]]\n[[/ol]]\n* b\n[[/ol]]\n[[/div]]',
        '<div class="case-ak-105">\n<ol>\n<li>u\n<ul>\n<li>b</li>\n</ul>\n</li>\n</ol>\n</div>',
    ),
    (
        'ak_105_standalone',
        '[[ol]]\n# [[ul]]\n[[li]]u[[/li]]\n[[/ol]]\n* b\n[[/ol]]',
        '<ol>\n<li>u\n<ul>\n<li>b</li>\n</ul>\n</li>\n</ol>\n<br />',
    ),
    # ak-003: blank line between adjacent explicit lists emits <br />
    (
        'ak_003_div_wrapped',
        '[[div class="case-ak-003"]]\n[[ul]][[li]]a[[/li]][[/ul]]\n\n[[ol]][[li]]b[[/li]][[/ol]]\n[[/div]]',
        '<div class="case-ak-003">\n<ul>\n<li>a</li>\n</ul>\n<br />\n<ol>\n<li>b</li>\n</ol>\n</div>',
    ),
    (
        'ak_003_standalone',
        '[[ul]][[li]]a[[/li]][[/ul]]\n\n[[ol]][[li]]b[[/li]][[/ol]]',
        '<ul>\n<li>a</li>\n</ul>\n<br />\n<ol>\n<li>b</li>\n</ol>\n<br />',
    ),
    # ak-004: native bullet followed by explicit [[ul]]
    (
        'ak_004_div_wrapped',
        '[[div class="case-ak-004"]]\n* [[ul]]\n[[li]]x[[/li]]\n[[/ul]]\n[[/div]]',
        '<div class="case-ak-004">\n<ul>\n<li>x</li>\n</ul>\n</div>',
    ),
    (
        'ak_004_standalone',
        '* [[ul]]\n[[li]]x[[/li]]\n[[/ul]]',
        '<ul>\n<li>x</li>\n</ul>',
    ),
    # ak-008: nested explicit list followed by text inside [[li]]
    (
        'ak_008_div_wrapped',
        '[[div class="case-ak-008"]]\n[[ol]][[li]]a\n[[ol]][[li]]b[[/li]][[/ol]]\nc[[/li]][[/ol]]\n[[/div]]',
        '<div class="case-ak-008">\n<ol>\n<li>a<br />\n<ol>\n<li>b</li>\n</ol>\nc</li>\n</ol>\n</div>',
    ),
    (
        'ak_008_standalone',
        '[[ol]][[li]]a\n[[ol]][[li]]b[[/li]][[/ol]]\nc[[/li]][[/ol]]',
        '<ol>\n<li>a<br />\n<ol>\n<li>b</li>\n</ol>\nc</li>\n</ol>\n<br />',
    ),
    # ak-002: blockquote anchor wrapping explicit list
    (
        'ak_002_div_wrapped',
        '[[div class="case-ak-002"]]\n> [[a href="#x"]]\n> [[ul]][[li]]x[[/li]][[/ul]]\n> [[/a]]\n[[/div]]',
        '<div class="case-ak-002">\n<blockquote>\n<p><a href="#x"><br /></a></p>\n<ul>\n<li>x</li>\n</ul>\n</blockquote>\n</div>',
    ),
    (
        'ak_002_standalone',
        '> [[a href="#x"]]\n> [[ul]][[li]]x[[/li]][[/ul]]\n> [[/a]]',
        '<blockquote>\n<p><a href="#x"><br /></a></p>\n<ul>\n<li>x</li>\n</ul>\n</blockquote>',
    ),
    # Controls: single-newline adjacent lists keep </ul><ol>; nested explicit list at end of [[li]]
    (
        'ctrl_single_nl_adjacent_lists',
        '[[ul]][[li]]a[[/li]][[/ul]]\n[[ol]][[li]]b[[/li]][[/ol]]',
        '<ul>\n<li>a</li>\n</ul>\n<ol>\n<li>b</li>\n</ol>\n<br />',
    ),
    (
        'ctrl_nested_explist_at_li_end',
        '[[ol]][[li]]a\n[[ol]][[li]]b[[/li]][[/ol]][[/li]][[/ol]]',
        '<ol>\n<li>a<br />\n<ol>\n<li>b</li>\n</ol>\n</li>\n</ol>\n<br />',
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
    pins = json.loads((ROOT / "conformance/superseded_overrides.json").read_text(encoding="utf-8"))
    overrides = {cid: row["expected_html"] for cid, row in pins["refcorr110"].items()}
    for cid, _, want in CASES:
        want = overrides.get(cid, want)
        actual = got.get(cid)
        if actual is None or 'EXPLIST_' in actual or 'NATLIST_' in actual or actual != want:
            failures.append((cid, want, actual))

    print(f'REFCORR110 explicit-list & EXPLIST_0 pins: {len(CASES) - len(failures)}/{len(CASES)} passed')
    for cid, want, actual in failures:
        print(f'  FAIL {cid}:\n    want: {want!r}\n    got:  {actual!r}')
    return 1 if failures else 0


if __name__ == '__main__':
    sys.exit(main())
