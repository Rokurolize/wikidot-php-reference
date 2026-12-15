#!/usr/bin/env python3
"""Verify REFCORR111: inline-crossing explicit-list and explicit-table live-parity fixes.

Grounded in frozen live Wikidot captures from the AK wave
(page ak-wave-master-clean-20261209-031720-3f42f440; zero live HTTP requests):
  - ak-005 (N10): explicit table cell + explicit list + `**\\n* * x**` keeps `**`
    literal instead of crossing `explicit_raw_nl` into `<strong>`.
  - ak-006 (N03): `[[span]]` crossing `[[ul]][[li]]b\\n\\nc[[/li]][[/ul]]` keeps
    `<br />\\n<br />` inside `<span>b<br />\\n<br /></span>` before `<p><span>c</span></p>`.
  - ak-007 (N01): `[[a href="#x"]]` + `__...__` crossing explicit `[[ul]]` closes
    at `<ul>` without reopening `<a>`/`<span>` in `<li>` or trailing text.
  - ak-011 (N02): `##red|...##` crossing blank line before nested explicit `[[ul]]`
    inside `[[li]]` rejects `##red|...##` and emits `\\n` (no `<br />`) before nested `<ul>`.
  - ak-022 (N08): `[[table]][[row]][[cell]]\\n* [[/cell]]\\n[[/cell]][[/row]][[/table]]`
    builds the table and foster-parents `[[/cell]]` before `<table><tr><td></td></tr></table>`.
"""
import json
import subprocess
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]

RENDER_CASES = [
    # ak-005: Strong must not cross explicit_raw_nl before nested native list
    (
        'ak_005_table_cell_explist_bold_native',
        '[[table]][[row]][[cell]][[ul]][[li]]**\n* * x**\n[[/li]][[/ul]][[/cell]][[/row]][[/table]]',
        '<table>\n<tr>\n<td>\n<ul>\n<li>**\n<ul>\n<li>* x**</li>\n</ul>\n</li>\n</ul>\n</td>\n</tr>\n</table>',
    ),
    # ak-006: Span crossing blank-line-split explicit list item preserves <br /><br />
    (
        'ak_006_span_crossing_blank_list_item',
        '[[span]]a[[ul]][[li]]b\n\nc[[/li]][[/ul]]d[[/span]]',
        '<p><span>a</span></p>\n<ul>\n<li><span>b<br />\n<br /></span>\n<p><span>c</span></p>\n</li>\n</ul>\n<span>d</span>',
    ),
    # ak-007: Anchor + underline crossing explicit list drops link/span in <li> and tail
    (
        'ak_007_anchor_inline_crossing_explicit_ul',
        '[[a href="#x"]]__a\n[[ul]][[li]]b[[/li]][[/ul]]\nb__[[/a]]',
        '<p><a href="#x"><span style="text-decoration: underline;">a<br /></span></a></p>\n<ul>\n<li>b</li>\n</ul>\nb',
    ),
    # ak-011: Color crossing blank line before nested explicit list is rejected
    (
        'ak_011_color_crossing_blank_nested_explist',
        '##red|a[[ul]][[li]]b\n\n[[ul]][[li]]x[[/li]][[/ul]][[/li]][[/ul]]d##',
        '<p>##red|a</p>\n<ul>\n<li>b\n<ul>\n<li>x</li>\n</ul>\n</li>\n</ul>\nd##',
    ),
    # ak-022: Native bullet consuming [[/cell]] inside explicit table cell foster-parents closer
    (
        'ak_022_explicit_table_bullet_cell_closer',
        '[[table]][[row]][[cell]]\n* [[/cell]]\n[[/cell]][[/row]][[/table]]',
        '[[/cell]]\n<table>\n<tr>\n<td></td>\n</tr>\n</table>',
    ),
    # Controls: non-regression boundaries
    (
        'ctrl_explist_blank_without_span',
        '[[ul]]\n[[li]]\nfirst\n\nsecond\n[[/li]]\n[[/ul]]',
        '<ul>\n<li>first\n<p>second<br /></p>\n</li>\n</ul>\n<br />',
    ),
    (
        'ctrl_color_same_line_explist',
        '##red|a[[ul]][[li]]b[[/li]][[/ul]]d##',
        '<p><span style="color: red">a</span></p>\n<ul>\n<li><span style="color: red">b</span></li>\n</ul>\n<span style="color: red">d</span>',
    ),
    (
        'ctrl_strong_same_line_control',
        '[[ul]][[li]]**bold**[[/li]][[/ul]]',
        '<ul>\n<li><strong>bold</strong></li>\n</ul>\n<br />',
    ),
    (
        'ctrl_explicit_table_invalid_residual_stays_literal',
        '[[table]][[row]][[cell]]a[[/cell]]stray[[/row]][[/table]]',
        '<p>[[table]][[row]][[cell]]a[[/cell]]stray[[/row]][[/table]]</p>',
    ),
]


def main() -> int:
    payload = ''.join(
        json.dumps({'id': cid, 'source': src}, ensure_ascii=False) + '\n'
        for cid, src, _ in RENDER_CASES
    )
    proc = subprocess.run(
        ['php', str(ROOT / 'harness' / 'batch.php'), 'render'],
        input=payload,
        text=True,
        capture_output=True,
        cwd=ROOT,
        timeout=120,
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
    pins = json.loads((ROOT / "conformance/superseded_overrides.json").read_text(encoding="utf-8"))
    overrides = {cid: row["expected_html"] for cid, row in pins["refcorr111"].items()}
    for cid, _, want in RENDER_CASES:
        want = overrides.get(cid, want)
        actual = got.get(cid, '')
        if actual != want:
            failures.append((cid, want, actual))

    print(
        f'REFCORR111 pins: {len(RENDER_CASES) - len(failures)}/{len(RENDER_CASES)}'
    )
    for cid, want, actual in failures:
        print(f'FAIL {cid}:')
        print(f'  want:   {want!r}')
        print(f'  actual: {actual!r}')
    return 1 if failures else 0


if __name__ == '__main__':
    raise SystemExit(main())
