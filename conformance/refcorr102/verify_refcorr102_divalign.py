#!/usr/bin/env python3
"""Verify REFCORR102 alignment pins (Rokurolize/wikidot-php-reference#126).

Pinned against saved live Wikidot batch page:
  - URL: https://sandbox-for-codex.wikidot.com/ad6-realworld-top30-20261208-223759-826c7688
  - revision_no=0, revision_id=1548887017, fetch_mode=amc_listpages_content, stable=True
  - Triggered on real-world cases ad6_08_collapsible_rich_mc01825,
    ad6_13_blockquote_nested_mc03673, and ad6_18_inline_style_mc02339

Covers:
  - #126 minimal reproducer ([[div]] + [[footnoteblock]] expanding unclosed [[span]])
  - Standalone [[footnoteblock]] without outer [[div]] (Footnoteitem/Footnoteblock tracking)
  - Unclosed [[span]] crossing out of [[div]]...[[/div]] before two [[=]]...[[/=]] blocks
  - Unclosed [[size]] crossing out of [[collapsible]]...[[/collapsible]] before [[=]]...[[/=]]
  - [[span]] opened inside [[div]] -> [[=]]...[[/=]] then crossing [[/div]] before later [[=]]
  - Controls preserving REFCORR55 reopened-center <br /><br /> (B6 & C2 shapes)
  - Control for balanced [[span]] inside [[div]] before [[=]]...[[/=]]
"""
import json
import subprocess
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]

CASES = [
    (
        'c01_issue126_div_footnoteblock',
        '[[div]]\n[[footnoteblock]]\n[[/div]]\n\n[[=]]\nA\n[[/=]]\n\n[[=]]\n> B\n[[/=]]\n\nx[[footnote]][[span]]f[[/footnote]]\n[[/span]]',
        '<div>\n<div class="footnotes-footer">\n<div class="title">Footnotes</div>\n<div class="footnote-footer" id="footnote-1"><a href="javascript:;" onclick="WIKIDOT.page.utils.scrollToReference(\'footnoteref-1\')">1</a>. <span>f</span></div>\n</div>\n</div>\n<div style="text-align: center;">\n<p><span>A</span></p>\n</div>\n<div style="text-align: center;">\n<blockquote>\n<p><span>B</span></p>\n</blockquote>\n</div>\n<p><span>x<sup class="footnoteref"><a id="footnoteref-1" href="javascript:;" class="footnoteref" onclick="WIKIDOT.page.utils.scrollToReference(\'footnote-1\')">1</a></sup><br /></span></p>',
    ),
    (
        'c02_footnoteblock_no_div',
        '[[footnoteblock]]\n\n[[=]]\nA\n[[/=]]\n\n[[=]]\n> B\n[[/=]]\n\nx[[footnote]][[span]]f[[/footnote]]\n[[/span]]',
        '<div class="footnotes-footer">\n<div class="title">Footnotes</div>\n<div class="footnote-footer" id="footnote-1"><a href="javascript:;" onclick="WIKIDOT.page.utils.scrollToReference(\'footnoteref-1\')">1</a>. <span>f</span></div>\n</div>\n<div style="text-align: center;">\n<p><span>A</span></p>\n</div>\n<div style="text-align: center;">\n<blockquote>\n<p><span>B</span></p>\n</blockquote>\n</div>\n<p><span>x<sup class="footnoteref"><a id="footnoteref-1" href="javascript:;" class="footnoteref" onclick="WIKIDOT.page.utils.scrollToReference(\'footnote-1\')">1</a></sup><br /></span></p>',
    ),
    (
        'c03_div_span_leak',
        '[[div]]\n[[span]]x\n[[/div]]\n\n[[=]]\nA\n[[/=]]\n\n[[=]]\n> B\n[[/=]]\n\n[[/span]]',
        '<div>\n<p><span>x</span></p>\n</div>\n<div style="text-align: center;">\n<p><span>A</span></p>\n</div>\n<div style="text-align: center;">\n<blockquote>\n<p><span>B</span></p>\n</blockquote>\n</div>',
    ),
    (
        'c04_collapsible_size_leak',
        '[[collapsible show="s" hide="h"]]\n[[size 120%]]x\n[[/collapsible]]\n\n[[=]]\nA\n[[/=]]\n\n[[=]]\n> B\n[[/=]]\n\n[[/size]]',
        '<div class="collapsible-block">\n<div class="collapsible-block-folded"><a class="collapsible-block-link" href="javascript:;">s</a></div>\n<div class="collapsible-block-unfolded" style="display:none">\n<div class="collapsible-block-unfolded-link"><a class="collapsible-block-link" href="javascript:;">h</a></div>\n<div class="collapsible-block-content">\n<p><span style="font-size:120%;">x</span></p>\n</div>\n</div>\n</div>\n<div style="text-align: center;">\n<p><span style="font-size:120%;">A</span></p>\n</div>\n<div style="text-align: center;">\n<blockquote>\n<p><span style="font-size:120%;">B</span></p>\n</blockquote>\n</div>',
    ),
    (
        'c05_div_centered_span_crosses_div_end',
        '[[div]]\n[[=]]\n[[span]]A\n[[/=]]\n[[/div]]\n\n[[=]]\n> B\n[[/=]]\n\n[[/span]]',
        '<div>\n<div style="text-align: center;">\n<p><span>A</span></p>\n</div>\n</div>\n<div style="text-align: center;">\n<blockquote>\n<p><span>B</span></p>\n</blockquote>\n</div>',
    ),
    (
        'c06_ctrl_refcorr55_centered_size_reopen',
        '[[=]]\n[[size 85%]]\nlead\n[[/=]]\n* item\n[[=]]\nmid\n[[/=]]\n[[/size]]\n[[/=]]',
        '<div style="text-align: center;">\n<p><span style="font-size:85%;"><br />\nlead</span></p>\n</div>\n<ul>\n<li><span style="font-size:85%;">item</span></li>\n</ul>\n<div style="text-align: center;"><span style="font-size:85%;"><br />\n<br /></span>\n<p><span style="font-size:85%;">mid</span></p>\n</div>\n<span style="font-size:85%;"><br /></span><br />\n[[/=]]',
    ),
    (
        'c07_ctrl_refcorr55_top_level_size_reopen',
        '[[>]]\npub\n[[/>]]\n[[size 150%]]before\n[[=]]\nfirst\n[[/=]]\n* item\n[[=]]\nsecond\n[[/=]]\n[[/size]]\nafter',
        '<div style="text-align: right;">\n<p>pub</p>\n</div>\n<br />\n<span style="font-size:150%;">before<br /></span>\n<div style="text-align: center;"><span style="font-size:150%;"><br />\n<br /></span>\n<p><span style="font-size:150%;">first</span></p>\n</div>\n<ul>\n<li><span style="font-size:150%;">item</span></li>\n</ul>\n<div style="text-align: center;"><span style="font-size:150%;"><br />\n<br /></span>\n<p><span style="font-size:150%;">second</span></p>\n</div>\n<span style="font-size:150%;"><br /></span><br />\nafter',
    ),
    (
        'c08_ctrl_balanced_span_in_div',
        '[[div]]\n[[span]]x[[/span]]\n[[/div]]\n\n[[=]]\nA\n[[/=]]\n\n[[=]]\n> B\n[[/=]]',
        '<div>\n<p><span>x</span></p>\n</div>\n<div style="text-align: center;">\n<p>A</p>\n</div>\n<div style="text-align: center;">\n<blockquote>\n<p>B</p>\n</blockquote>\n</div>',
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
    ledger = json.loads((ROOT / "conformance/superseded_overrides.json").read_text(encoding="utf-8"))
    for cid, _, want in CASES:
        want = ledger["refcorr102"].get(cid, {}).get("expected_html", want)
        actual = got.get(cid)
        if actual != want:
            failures.append((cid, want, actual))

    print(f'REFCORR102 divalign pins: {len(CASES) - len(failures)}/{len(CASES)} passed')
    for cid, want, actual in failures:
        print(f'  FAIL {cid}:\n    want: {want!r}\n    got:  {actual!r}')
    return 1 if failures else 0


if __name__ == '__main__':
    sys.exit(main())
