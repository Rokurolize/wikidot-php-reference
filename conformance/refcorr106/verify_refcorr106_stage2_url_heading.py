#!/usr/bin/env python3
"""Verify REFCORR106 AG6 Cluster #6 (Stage2Purifier list structural crossing) and audited guards for Clusters #7, #8, and Raw vs Comment.

Zero live Wikidot HTTP calls. All assertions are grounded in existing frozen
saved-page captures and conformance pins:
  - Cluster #6 (FIXED in text-wiki/Text/Wiki/Internal/Stage2Purifier.php):
      Adds outputHasListStructuralCrossing() to needsStage2Purify() so Stage 2
      libtidy repair runs when <ul>/<ol>/<li> is unclosed at EOF, leaves an
      unclosed <li> before a sibling <li>, has a stray list closer, or crosses
      another container boundary (e.g. [[=]]/[[div]] or [[table]] crossing
      [[ul]]/[[ol]]/[[li]]).
      - gem-f6-live-results::i2224_bq_ol_skip1_back flips from Stage 1 unclosed
        <li style="list-style: none; display: inline"> to byte-exact live match.
      - k6-live-batch::k6-2360-* crossed [[=]]/[[ul]]/[[div]] cases and crossed
        [[ul]][[li]][[table]]...[[/li]][[/ul]]... now enter Stage 2 repair.
      - refcorr85::1900-uppercase-ul-absorbs-following preserves its live-pinned
        output with 0 fail-flips.
      - Well-formed explicit [[ul]]/[[ol]] stays on Stage 1 (no spurious trigger).
  - Cluster #7 (DEFERRED — Url.php `[*http://ab|\\c]` `target="_blank"`):
      conformance/refcorr80/captures.json explicitly records
      `target_attribute_observed: false`, conformance/refcorr80/verify_refcorr80.py
      pins `target == '_blank'` on t5-0699 and t5-0702, and REFCORR98 already
      documented this capture artifact. Guarded here against regression.
  - Cluster #8 (DEFERRED — Heading.php empty `+ `):
      REFCORR93 (#2396) settled from saved live captures (g10-live-results
      `i2287_h2_space`, `i2287_h6_spaces`, blindspot-h9-live `hdg-notoc-empty`,
      and refcorr85 `1900-empty-toc-headings`) that whitespace-only heading lines
      emit nothing and consume no tocN ID, pinned by verify_refcorr37.py,
      verify_refcorr85.py, and verify_refcorr93.py. Guarded here against regression.
  - Raw vs Comment (DEFERRED — Tier 4 Text/Wiki.php:$rules untouched):
      `[!-- a@@ --]@@@@x` already matches live Wikidot byte-for-byte
      (refcorr98::ctrl-comment-raw-plain), and Text/Wiki.php:$rules is a Tier 4
      PARITY-INVARIANT zone. Guarded here against regression.
"""
import json
import subprocess
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]

CASES = [
    # Cluster #6: Stage 2 Tidy triggers for unclosed / crossed ul/ol/li
    (
        'c01_i2224_bq_ol_skip1_back',
        '> # a\n>   # b\n>  # c',
        (
            '<blockquote>\n'
            '<ol>\n'
            '<li>a\n'
            '<ol>\n'
            '<li style="list-style: none; display: inline">\n'
            '<ol>\n'
            '<li>b</li>\n'
            '</ol>\n'
            '</li>\n'
            '<li>c</li>\n'
            '</ol>\n'
            '</li>\n'
            '</ol>\n'
            '</blockquote>'
        ),
    ),
    (
        'c02_k6_2360_min',
        '[[=]]\n[[ul]]\n[[div]]\n[[/=]]\n[[/div]]\n[[/ul]]',
        '<div style="text-align: center;"></div>\n<br />',
    ),
    (
        'c03_k6_2360_no_div',
        '[[=]]\n[[ul]]\nhello\n[[/=]]\n[[/ul]]',
        (
            '<div style="text-align: center;">\n'
            '<ul>\n'
            '<li style="list-style: none">hello</li>\n'
            '</ul>\n'
            '</div>\n'
            '<br />'
        ),
    ),
    (
        'c04_ul_li_table_crossed',
        '[[ul]][[li]][[table]][[row]][[cell]]x[[/li]][[/ul]][[/cell]][[/row]][[/table]]',
        '<ul>\n<li>\n<table>\n<tr>\n<td>x</td>\n</tr>\n</table>',
    ),
    (
        'c05_ctrl_uppercase_ul_absorbs',
        '[[UL]]\n[[LI]]A[[/LI]]\n[[LI]]B[[/LI]]\n[[/UL]]\n\nAFTER',
        '<ul>\n<li>A</li>\n<li>B<br />\nAFTER',
    ),
    (
        'c06_ctrl_wellformed_explicit_ul',
        '[[ul]]\n[[li]]a[[/li]]\n[[/ul]]',
        '<ul>\n<li>a</li>\n</ul>\n<br />',
    ),
    # Audited / deferred sub-cluster guards (0 fail-flips, 0 Tier 4 violations)
    (
        'c07_guard_cluster7_url_star_bracket',
        '[*http://ab|\\c]',
        '<p>[<a href="http://ab|/c" target="_blank">http://ab|\\c</a>]</p>',
    ),
    (
        'c08_guard_cluster8_empty_heading',
        'before\n+ \nafter',
        '<p>before</p>\n<p>after</p>',
    ),
    (
        'c09_guard_raw_vs_comment',
        '[!-- a@@ --]@@@@x',
        '<p>[!&#8212; a<span style="white-space: pre-wrap;">&#32;--]</span>@@x</p>',
    ),
]


def verify_predicate() -> list[str]:
    php_code = r"""
require 'text-wiki/Text/Wiki/Internal/Stage2Purifier.php';
$tests = [
    ['unclosed_ul_eof', "<ul>\n<li>A</li>\n<li>B<br />\nAFTER", true],
    ['unclosed_li_sibling', "<ol><li>a<ol><li style=\"list-style: none; display: inline\"><ol><li>b</li></ol><li>c</li></ol></li></ol>", true],
    ['crossed_div_in_ul', "<div style=\"text-align: center;\"><ul><li style=\"list-style: none\">hello</div></li></ul>", true],
    ['crossed_table_in_li', "<ul><li><table><tr><td>x</li></ul></td></tr></table>", true],
    ['stray_ul_close', "<p>x</p></ul>", true],
    ['wellformed_ul', "<ul>\n<li>a</li>\n</ul><br />", false],
    ['wellformed_nested_ul', "<ul><li>a<ul><li>b</li></ul></li></ul>", false],
];
$fails = [];
foreach ($tests as [$name, $html, $want]) {
    $got = Text_Wiki_Internal_Stage2Purifier::outputHasListStructuralCrossing($html);
    if ($got !== $want) {
        $fails[] = "$name: expected " . ($want ? 'true' : 'false') . ", got " . ($got ? 'true' : 'false');
    }
}
echo json_encode($fails);
"""
    proc = subprocess.run(
        ['php', '-r', php_code],
        cwd=ROOT,
        text=True,
        capture_output=True,
        timeout=30,
    )
    if proc.returncode != 0:
        return [f'php predicate check failed: {proc.stderr.strip()}']
    return json.loads(proc.stdout)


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
            got[row['id']] = row.get('output', row.get('error', '')).strip()

    failures = []
    for cid, _, want in CASES:
        actual = got.get(cid, '')
        if actual != want:
            failures.append((cid, want, actual))

    pred_failures = verify_predicate()

    print(
        f'REFCORR106 stage2-url-heading pins: {len(CASES) - len(failures)}/{len(CASES)} render, '
        f'{7 - len(pred_failures)}/7 predicate'
    )
    for cid, want, actual in failures:
        print(f'  FAIL {cid}:')
        print(f'    want: {want!r}')
        print(f'    got : {actual!r}')
    for pf in pred_failures:
        print(f'  PRED FAIL: {pf}')

    return 1 if (failures or pred_failures) else 0


if __name__ == '__main__':
    sys.exit(main())
