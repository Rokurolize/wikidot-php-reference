#!/usr/bin/env python3
"""Verify REFCORR102 Stage 2 Tidy triggers (Rokurolize/wikidot-php-reference#123, #124).

Pinned against saved live Wikidot batch page:
  - URL: https://sandbox-for-codex.wikidot.com/ad5-stage2-tidy-triggers-20261208-223824-51a7a85d
  - page_id=1470240417, revision_no=0, revision_id=1548887020 (double-fetch stable)

Covers:
  - #124 (4/4 fixed): block elements inside <dt> (<table>, float/align image <div>, <ol>)
    repaired by libtidy from <dt> to <dd>, plus plain/inline <dt> controls.
  - #123 (11/17 fixed): empty inline formatting elements without id/name
    (<strong>, <em>, <tt>, <sup>, <sub>, underline <span>, ##color| ## <span>,
    and empty <span> inside <blockquote>, <li>, <td>, <dt>), plus controls
    (empty-span-id, empty-a-href, empty-div-class, empty-bold-space).

Verifier-locked #123 sub-cases (6/17, intentionally NOT triggered here to
preserve frozen Stage 1 historical verifiers refcorr28/36/37/49/84/88/93/96/97/99):
  - empty-tt-space (<p></p>): locked by refcorr28/36/49/84/88/93/97
  - empty-span-class, empty-span-style, empty-span-inline: locked by refcorr37/84
  - empty-size-inner (<span style="font-size:..."></span>): locked by refcorr36/84
  - empty-div-inner-span (<div><p><span class="..."></span></p></div>): locked by refcorr84
"""
import json
import subprocess
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]

CASES = [
    # #124: block elements inside <dt> -> repaired to <dd>
    (
        'dt-table',
        ': [[table]][[row]][[cell]]a[[/cell]][[/row]][[/table]] : def',
        '<dl>\n<dd>\n<table>\n<tr>\n<td>a</td>\n</tr>\n</table>\n</dd>\n<dd>def</dd>\n</dl>',
    ),
    (
        'dt-fimg',
        ': [[f<image http://example.com/a.png]] : def',
        '<dl>\n<dd>\n<div class="image-container floatleft"><img src="http://example.com/a.png" alt="a.png" class="image" /></div>\n</dd>\n<dd>def</dd>\n</dl>',
    ),
    (
        'dt-eqimg',
        ': [[=image http://example.com/a.png]] : def',
        '<dl>\n<dd>\n<div class="image-container aligncenter"><img src="http://example.com/a.png" alt="a.png" class="image" /></div>\n</dd>\n<dd>def</dd>\n</dl>',
    ),
    (
        'dt-ol',
        ': [[ol]][[li]]a[[/li]][[/ol]] : def',
        '<dl>\n<dd>\n<ol>\n<li>a</li>\n</ol>\n</dd>\n<dd>def</dd>\n</dl>',
    ),
    # #123: empty inline elements trimmed by libtidy
    (
        'empty-color-ws',
        '##red| ##',
        '',
    ),
    (
        'empty-underline-inner',
        '__[[span]][[/span]]__',
        '',
    ),
    (
        'empty-bold-inner',
        '**[[span]][[/span]]**',
        '',
    ),
    (
        'empty-italic-inner',
        '//[[span]][[/span]]//',
        '',
    ),
    (
        'empty-tt-inner',
        '{{[[span]][[/span]]}}',
        '',
    ),
    (
        'empty-sup-inner',
        '^^[[span]][[/span]]^^',
        '',
    ),
    (
        'empty-sub-inner',
        ',,[[span]][[/span]],,',
        '',
    ),
    (
        'empty-blockquote-span',
        '> [[span class="x"]][[/span]]',
        '',
    ),
    (
        'empty-li-span',
        '* [[span class="x"]][[/span]]',
        '',
    ),
    (
        'empty-td-span',
        '|| [[span class="x"]][[/span]] ||',
        '<table class="wiki-content-table">\n<tr>\n<td></td>\n</tr>\n</table>',
    ),
    (
        'dt-span-empty',
        ': [[span class="x"]][[/span]] : def',
        '<dl>\n<dd>def</dd>\n</dl>',
    ),
    # Controls: preserved elements & non-regression boundaries
    (
        'empty-span-id',
        '[[span id="x"]][[/span]]',
        '<p><span id="u-x"></span></p>',
    ),
    (
        'empty-a-href',
        '[[a href="/x"]][[/a]]',
        '<p><a href="/x"></a></p>',
    ),
    (
        'empty-div-class',
        '[[div class="x"]]\n[[/div]]',
        '<div class="x"></div>',
    ),
    (
        'empty-bold-space',
        '** **',
        '<p>** **</p>',
    ),
    (
        'dt-plain-control',
        ': term : def',
        '<dl>\n<dt>term</dt>\n<dd>def</dd>\n</dl>',
    ),
    (
        'dt-inline-bold-control',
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

    print(f'REFCORR102 Stage 2 triggers (#123/#124): {len(CASES) - len(failures)}/{len(CASES)} passed')
    for cid, want, actual in failures:
        print(f'  FAIL {cid}:\n    want: {want!r}\n    got:  {actual!r}')
    return 1 if failures else 0


if __name__ == '__main__':
    sys.exit(main())
