#!/usr/bin/env python3
"""Verify REFCORR116: indented-comment empty-lead block boundary fixes and
audited www.wikidot.com stale-cache non-regression controls.

Grounded in saved-page live Wikidot captures on sandbox-for-codex (REFCORR115,
2026-12-09; zero live HTTP requests during verification):
  - ao4-z5-indented-comment-table: an indented-only comment line (`  [!-- c --]`)
    between two simple `||` tables leaves the separating `<br />` bare instead
    of wrapping it in `<p><br /></p>`.
  - ao4-z5-indented-comment-deflist: an indented-only comment line (`  [!-- c --]`)
    between two `: term : def` definition lists leaves the separating `<br />`
    bare instead of wrapping it in `<p><br /></p>`.

Audited and deferred www.wikidot.com doc-page items (pinned as controls):
  - S128-01 (`Intro line:\\n|| a || b ||`): modern live Wikidot saved pages on
    sandbox-for-codex emit bare `Intro line:<br />\\n<table...>` (pinned by
    REFCORR16, REFCORR37, REFCORR44, REFCORR54, and `conformance/para/`). The
    `<p>Intro line:<br/></p>` HTML on `www.wikidot.com/doc-wiki-syntax:*` is a
    stale legacy cached render (note `<br/>` without space).
  - S128-02 (`[wikipedia:Albert_Einstein]`): modern live Wikidot saved pages on
    sandbox-for-codex resolve all five resetWiki interwiki templates over
    `https://` (pinned by `harness/wiki-config.php` and `conformance/inline1/`
    probes `muse-probe-r2in1-x-x21`, `-x24`). The `http://` href on
    `www.wikidot.com/doc-wiki-syntax:links` is likewise a stale legacy render.
"""
import json
import subprocess
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]

RENDER_CASES = [
    # Fixed: indented comment between two || tables emits bare <br />
    (
        'ao4_z5_indented_comment_table',
        '|| a || b ||\n  [!-- c --]\n|| c || d ||',
        (
            '<table class="wiki-content-table">\n'
            '<tr>\n'
            '<td>a</td>\n'
            '<td>b</td>\n'
            '</tr>\n'
            '</table>\n'
            '<br />\n'
            '<table class="wiki-content-table">\n'
            '<tr>\n'
            '<td>c</td>\n'
            '<td>d</td>\n'
            '</tr>\n'
            '</table>'
        ),
    ),
    # Fixed: indented comment between two : term : def lists emits bare <br />
    (
        'ao4_z5_indented_comment_deflist',
        ': t1 : d1\n  [!-- c --]\n: t2 : d2',
        (
            '<dl>\n'
            '<dt>t1</dt>\n'
            '<dd>d1</dd>\n'
            '</dl>\n'
            '<br />\n'
            '<dl>\n'
            '<dt>t2</dt>\n'
            '<dd>d2</dd>\n'
            '</dl>'
        ),
    ),
    # Negative control: indented comment between prose lines still stays in <p>
    (
        'indented_comment_prose_control',
        'line1\n  [!-- c --]\nline2',
        '<p>line1<br />\n<br />\nline2</p>',
    ),
    # Negative control: unindented comment between || rows still merges into one table
    (
        'unindented_comment_table_control',
        '|| a || b ||\n[!-- c --]\n|| c || d ||',
        (
            '<table class="wiki-content-table">\n'
            '<tr>\n'
            '<td>a</td>\n'
            '<td>b</td>\n'
            '</tr>\n'
            '<tr>\n'
            '<td>c</td>\n'
            '<td>d</td>\n'
            '</tr>\n'
            '</table>'
        ),
    ),
    # Negative control: indented comment before standalone prose stays wrapped in <p>
    (
        'indented_comment_before_prose_control',
        '  [!-- c --]\nhello',
        '<p><br />\nhello</p>',
    ),
    # Deferred S128-01 control: modern live Wikidot keeps table lead bare
    (
        's128_01_table_lead_modern_live_control',
        'Intro line:\n|| a || b ||',
        (
            'Intro line:<br />\n'
            '<table class="wiki-content-table">\n'
            '<tr>\n'
            '<td>a</td>\n'
            '<td>b</td>\n'
            '</tr>\n'
            '</table>'
        ),
    ),
    # Deferred S128-02 control: modern live Wikidot uses https:// for wikipedia interwiki
    (
        's128_02_wikipedia_https_modern_live_control',
        '[wikipedia:Albert_Einstein]',
        (
            '<p><a href="https://en.wikipedia.org/wiki/Albert_Einstein" '
            'onclick="window.open(this.href, \'_blank\'); return false;">'
            'Albert_Einstein</a></p>'
        ),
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

    print(f'REFCORR116 pins: {len(RENDER_CASES) - len(failures)}/{len(RENDER_CASES)} passed')
    for cid, want, actual in failures:
        print(f'  FAIL {cid}:')
        print(f'    want: {want!r}')
        print(f'    got:  {actual!r}')
    return 1 if failures else 0


if __name__ == '__main__':
    sys.exit(main())
