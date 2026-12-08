#!/usr/bin/env python3
"""Verify REFCORR102 explicit-list block-token pins (Rokurolize/wikidot-php-reference#127).

Pinned against saved live Wikidot batch page (never deleted):
  - URL: https://sandbox-for-codex.wikidot.com/ad6-realworld-top30-20261208-223759-826c7688
  - revision_no=0, revision_id=1548887017, fetch_mode=amc_listpages_content, stable=True
  - Case: ad6_27_math_block_p02748

Covers #127 and related explicit-list block-rule boundaries + controls:
  1. ad6_27_math_block_p02748: exact live-pinned [[tabview]]+[[math]] inside [[span]]/[[li]]/[[ul]] wrapped in **...**
  2. min_repro_tabview_math: minimal #127 reproducer (**[[ul]][[li]][[tabview]]...[[math]]...[[/ul]]**)
  3. lead_then_math_block: standalone [[math]] after blank line in [[li]] (no <p>, preserves \\n\\n against **...**)
  4. lead_then_code_block: standalone [[code]] after blank line in [[li]] (no <p>, preserves \\n\\n against **...**)
  5. lead_then_tabview: [[tabview]] after blank line in [[li]] (no synthetic <p> around tabview)
  6. footnoteblock_in_li: [[footnoteblock]] inside [[li]] (no split <p></div></div></p>)
  7. ctrl_two_prose_paragraphs: normal two-paragraph [[li]] still wraps second prose segment in <p>
  8. ctrl_inline_strong_in_li: single-line **bold** inside [[li]] still renders <strong>
"""
import json
import subprocess
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]

CASES = [
    (
        'ad6_27_math_block_p02748',
        '[[collapsible]]\n[[table]]\n[[row]]\n[[cell]]\n**[[ul]]\n[[li]]\n[[span]]\n[[tabview]]\n[[tab A]]\n[[math]]\nm\n[[/math]]\n[[/tab]]\n[[/tabview]]\n[[/span]]\n[[/li]]\n[[/ul]]**\n[[/cell]]\n[[/row]]\n[[/table]]\n[[/collapsible]]',
        (
            '<div class="collapsible-block">\n'
            '<div class="collapsible-block-folded"><a class="collapsible-block-link" href="javascript:;">+&nbsp;show&nbsp;block</a></div>\n'
            '<div class="collapsible-block-unfolded" style="display:none">\n'
            '<div class="collapsible-block-unfolded-link"><a class="collapsible-block-link" href="javascript:;">–&nbsp;hide&nbsp;block</a></div>\n'
            '<div class="collapsible-block-content">\n'
            '<table>\n'
            '<tr>\n'
            '<td>**\n'
            '<ul>\n'
            '<li><span><br />\n'
            '<script type="text/javascript" src="/common--javascript/yahooui/element-beta-min.js"></script> \n'
            '<script type="text/javascript" src="/common--javascript/yahooui/tabview-min.js"></script></span>\n'
            '<div id="wiki-tabview-0" class="yui-navset">\n'
            '<ul class="yui-nav">\n'
            '<li class="selected"><span><a href="javascript:;"><em>A</em></a></span></li>\n'
            '</ul>\n'
            '<div class="yui-content">\n'
            '<div id="wiki-tab-0-0"><span><span class="equation-number">(1)</span></span>\n'
            '<div class="math-equation" id="equation-1">\\begin{equation} m \\end{equation}</div>\n'
            '</div>\n'
            '</div>\n'
            '</div>\n'
            '<script type="text/javascript">\n'
            '//<![CDATA[\n'
            '(function(){\n'
            '        var tabView0 = new YAHOO.widget.TabView(\'wiki-tabview-0\');\n'
            '})();\n'
            '//]]>\n'
            '</script><br />\n'
            '<br /></li>\n'
            '</ul>\n'
            '**</td>\n'
            '</tr>\n'
            '</table>\n'
            '</div>\n'
            '</div>\n'
            '</div>'
        ),
    ),
    (
        'min_repro_tabview_math',
        '**[[ul]]\n[[li]]\n[[tabview]]\n[[tab A]]\n[[math]]\nm\n[[/math]]\n[[/tab]]\n[[/tabview]]\n[[/li]]\n[[/ul]]**',
        (
            '**<ul>\n'
            '<li><script type="text/javascript" src="/common--javascript/yahooui/element-beta-min.js"></script>\n'
            '<script type="text/javascript" src="/common--javascript/yahooui/tabview-min.js"></script>'
            '<div id="wiki-tabview-0" class="yui-navset"><ul class="yui-nav">'
            '<li class="selected"><a href="javascript:;"><em>A</em></a></li></ul>'
            '<div class="yui-content"><div id="wiki-tab-0-0"><span class="equation-number">(1)</span>\n'
            '<div class="math-equation" id="equation-1">\\begin{equation} m \\end{equation}</div>'
            '</div></div></div><script type="text/javascript">\n'
            '(function(){\n'
            '\tvar tabView0 = new YAHOO.widget.TabView(\'wiki-tabview-0\');\n'
            '})();\n'
            '</script><br /></li>\n'
            '</ul>**'
        ),
    ),
    (
        'lead_then_math_block',
        '**[[ul]]\n[[li]]\na\n\n[[math]]\nm\n[[/math]]\n[[/li]]\n[[/ul]]**',
        '**<ul>\n<li>a<span class="equation-number">(1)</span>\n<div class="math-equation" id="equation-1">\\begin{equation} m \\end{equation}</div></li>\n</ul>**',
    ),
    (
        'lead_then_code_block',
        '**[[ul]]\n[[li]]\na\n\n[[code]]\nk\n[[/code]]\n[[/li]]\n[[/ul]]**',
        '**<ul>\n<li>a\n<div class="code">\n<pre><code>k</code></pre></div>\n\n<br /></li>\n</ul>**',
    ),
    (
        'lead_then_tabview',
        '[[ul]]\n[[li]]\na\n\n[[tabview]]\n[[tab A]]\nt\n[[/tab]]\n[[/tabview]]\n[[/li]]\n[[/ul]]',
        (
            '<ul>\n'
            '<li>a<script type="text/javascript" src="/common--javascript/yahooui/element-beta-min.js"></script>\n'
            '<script type="text/javascript" src="/common--javascript/yahooui/tabview-min.js"></script>'
            '<div id="wiki-tabview-0" class="yui-navset"><ul class="yui-nav">'
            '<li class="selected"><a href="javascript:;"><em>A</em></a></li></ul>'
            '<div class="yui-content"><div id="wiki-tab-0-0"><p>t</p>\n\n'
            '</div></div></div><script type="text/javascript">\n'
            '(function(){\n'
            '\tvar tabView0 = new YAHOO.widget.TabView(\'wiki-tabview-0\');\n'
            '})();\n'
            '</script><br /></li>\n'
            '</ul><br />'
        ),
    ),
    (
        'footnoteblock_in_li',
        'a[[footnote]]b[[/footnote]]\n[[ul]]\n[[li]][[footnoteblock]][[/li]]\n[[/ul]]',
        (
            'a<sup class="footnoteref"><a id="footnoteref-1" href="javascript:;" class="footnoteref" '
            'onclick="WIKIDOT.page.utils.scrollToReference(\'footnote-1\')">1</a></sup><br />\n'
            '<ul>\n'
            '<li><div class="footnotes-footer"><div class="title">Footnotes</div>'
            '<div class="footnote-footer" id="footnote-1">'
            '<a href="javascript:;" onclick="WIKIDOT.page.utils.scrollToReference(\'footnoteref-1\')">1</a>. b'
            '</div></div><br /></li>\n'
            '</ul><br />'
        ),
    ),
    (
        'ctrl_two_prose_paragraphs',
        '[[ul]]\n[[li]]\na\n\nb\n[[/li]]\n[[/ul]]',
        '<ul>\n<li>a <p>b<br /></p>\n\n</li>\n</ul><br />',
    ),
    (
        'ctrl_inline_strong_in_li',
        '[[ul]]\n[[li]]**bold**[[/li]]\n[[/ul]]',
        '<ul>\n<li><strong>bold</strong></li>\n</ul><br />',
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

    print(f'REFCORR102 explist-block #127 pins: {len(CASES) - len(failures)}/{len(CASES)} passed')
    for cid, want, actual in failures:
        print(f'  FAIL {cid}:\n    want: {want!r}\n    got:  {actual!r}')
    return 1 if failures else 0


if __name__ == '__main__':
    sys.exit(main())
