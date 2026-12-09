#!/usr/bin/env python3
"""Verify REFCORR112: block-boundary, anchor edge-space, tabview, and inline
empty explicit-list live-parity fixes from the AK-wave 3-way adjudication.

Grounded in saved-page live Wikidot captures on sandbox-for-codex
(ak-wave-master-clean-20261209-031720-3f42f440, revision 1548889764; zero live
HTTP requests during verification):
  - ak-052: `[[[page]]][[collapsible]][[/collapsible]]` leaves the leading
    Freelink `<a>` bare before `<div class="collapsible-block">` without `<p>`.
  - ak-066: `[[a]] \\n---- \\n[[/a]]` preserves the trailing space before `\\n`
    inside `[[a]]` so `Horiz` does not split the anchor (`&#8212;&#8212;`).
  - ak-038: `[[tabview]]\\n[[tab ]] x [[/tab]][[tab G]] g [[/tab]]\\n[[/tabview]]`
    leaves the failed `[[tab ]]` literal bare before `tabStart` in `.yui-content`.
  - ak-071: `[[#ifexpr 1 == 1 | [[span]][[/span]] | [[ul]][[/ul]]]]` preserves
    the trailing `]]` after inline empty `[[ul]][[/ul]]` and splits `<p>` via
    Stage 2 libtidy to `<p>[[span[[/span]] |</p>\\n]]`.

Audited non-bugs (batch_clean wrapper artifacts, verified against live captures):
  - ak-001 / ak-009: standalone EOF ` _` produces bare `<br />`s on live
    (pinned by refcorr37 PROBE-TERMINAL_HR3); inside a `[[div]]` wrapper
    snapshot-127 already emits `<p><br /></p>` / `<hr /><p><br /><br /></p>`.
  - ak-049: live `batch_clean` capture was corrupted by `ak-014`'s unclosed
    `[[=]]` demoting `ak-049`'s `[[=]]` via recursive Divalign backtracking.
"""
import json
import subprocess
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]

RENDER_CASES = [
    # ak-052: Freelink leading directly into a block opener stays bare
    (
        'ak052_freelink_collapsible',
        '[[[page]]][[collapsible]][[/collapsible]]',
        (
            '<a class="newpage" href="/page">page</a>'
            '<div class="collapsible-block">'
            '<div class="collapsible-block-folded">'
            '<a class="collapsible-block-link" href="javascript:;">+&nbsp;show&nbsp;block</a>'
            '</div>'
            '<div class="collapsible-block-unfolded" style="display:none">'
            '<div class="collapsible-block-unfolded-link">'
            '<a class="collapsible-block-link" href="javascript:;">–&nbsp;hide&nbsp;block</a>'
            '</div>'
            '<div class="collapsible-block-content"></div>'
            '</div>'
            '</div>'
        ),
    ),
    (
        'ak052_freelink_prose_control',
        '[[[page]]] text',
        '<p><a class="newpage" href="/page">page</a> text</p>',
    ),
    # ak-066: Anchor must not strip trailing space before newline
    (
        'ak066_anchor_dashes_trailing_space',
        '[[a]] \n---- \n[[/a]]',
        '<p><a href=""><br />\n&#8212;&#8212;<br />\n</a></p>',
    ),
    (
        'ak066_anchor_horiz_control',
        '[[a]]\n----\n[[/a]]',
        '<p><a href=""></a></p>\n<hr />\n<p><a href=""></a></p>',
    ),
    # ak-038: Failed [[tab ]] literal before tabStart stays bare in .yui-content
    (
        'ak038_tabview_failed_tab_lead',
        '[[tabview]]\n[[tab ]] x [[/tab]][[tab G]] g [[/tab]]\n[[/tabview]]',
        (
            '<script type="text/javascript" src="/common--javascript/yahooui/tabview-min.js"></script>'
            '<div id="wiki-tabview-0" class="yui-navset">'
            '<ul class="yui-nav">'
            '<li class="selected"><a href="javascript:;"><em>G</em></a></li>'
            '</ul>'
            '<div class="yui-content">[[tab ]] x [[/tab]]'
            '<div id="wiki-tab-0-0"><p>g</p>\n\n</div>'
            '</div>'
            '</div>'
            '<script type="text/javascript">\n'
            'OZONE.dom.onDomReady(function(){\n'
            '\tvar tabView0 = new YAHOO.widget.TabView(\'wiki-tabview-0\');\n'
            '\t\t}, "dummy-ondomready-block");\n'
            '\t\n'
            '</script>'
        ),
    ),
    # ak-071: Inline empty [[ul]][[/ul]] preserves trailing ]] and splits <p>
    (
        'ak071_ifexpr_inline_empty_ul',
        '[[#ifexpr 1 == 1 | [[span]][[/span]] | [[ul]][[/ul]]]]',
        '<p>[[span[[/span]] |</p>\n]]',
    ),
    (
        'ak071_standalone_empty_ul_control',
        '[[ul]][[/ul]]\nx',
        'x',
    ),
    (
        'ak071_residual_bracket_nonempty_control',
        '[[ul]]\n[[li]]fused[[/li]]]\n[[/ul]]]',
        '<ul>\n<li>fused]</li>\n</ul>\n]',
    ),
    # Audited batch_clean controls (ak-001 / ak-009 inside [[div]] wrapper)
    (
        'ak001_divwrap_control',
        '[[div class="case-ak-001"]]\n+ \n _\n[[/div]]',
        '<div class="case-ak-001"><p><br />\n</p>\n\n</div>',
    ),
    (
        'ak009_divwrap_control',
        '[[div class="case-ak-009"]]\n-----\n _\n _\n[[/div]]',
        '<div class="case-ak-009"><hr />\n<p><br />\n<br />\n</p>\n\n</div>',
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
    for cid, _, want in RENDER_CASES:
        actual = got.get(cid, '')
        if actual != want:
            failures.append((cid, want, actual))

    print(f'REFCORR112 pins: {len(RENDER_CASES) - len(failures)}/{len(RENDER_CASES)} passed')
    for cid, want, actual in failures:
        print(f'  FAIL {cid}:')
        print(f'    want: {want!r}')
        print(f'    got:  {actual!r}')
    return 1 if failures else 0


if __name__ == '__main__':
    sys.exit(main())
