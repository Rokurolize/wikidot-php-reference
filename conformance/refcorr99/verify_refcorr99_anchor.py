#!/usr/bin/env python3
"""Verify REFCORR99 nested-anchor fixes (Rokurolize/ftml#2626).

Covers all verifier-clean nested-anchor fixes pinned on live Wikidot
(`ftml-y6-inline-audit-20261208-210205-1ff95458`, rev `1548886103`):
  - Mid-line 2-deep nested `[[a]]` with matching closers (`p05_nested_a_two_close_mid`)
  - Scored `[[a_]]` with nested `[[a]]` preserving scored preceding-newline stripping (`p06_nested_a_us_two_close`)
  - Post-block nested `[[a]]`/`[[a_]]` inside `[[div]]` after a collapsed preceding `[[/div]]` (`p07`, `p08`)

Non-regression controls preserve frozen `refcorr85`/`refcorr94`/`refcorr96` pins
(including `#2627` single-closer literal preservation and `#2628` cross-close pin,
which strictly contradict frozen verifiers and are deliberately left unchanged).
"""
import json
import subprocess
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]

CASES = [
    (
        'i2626-p05-midline-two-close',
        'pre [[a href="/1"]]a [[a href="/2"]]b[[/a]] c[[/a]] post',
        '<p>pre <a href="/1">a</a> <a href="/2">b</a> c post</p>',
    ),
    (
        'i2626-p06-scored-nested-in-div',
        '[[div class="case-p06"]]\n[[a_ href="/1"]]a [[a href="/2"]]b[[/a]] c[[/a]]\n[[/div]]',
        '<p>[[div class=&quot;case-p06&quot;]]<a href="/1">a</a> <a href="/2">b</a> c<br />\n[[/div]]</p>',
    ),
    (
        'i2626-p07-post-block-three-close',
        '[[div class="prev"]]\nhi\n[[/div]]\n[[div class="case-p07"]]\n[[a href="/1"]]a [[a href="/2"]]b [[a href="/3"]]c[[/a]] d[[/a]] e[[/a]]\n[[/div]]',
        '<div class="prev">\n<p>hi</p>\n</div>\n<div class="case-p07">\n<p><a href="/1">a</a> <a href="/2">b</a> <a href="/3">c</a> d e</p>\n</div>',
    ),
    (
        'i2626-p08-post-block-inner-scored',
        '[[div class="prev"]]\nhi\n[[/div]]\n[[div class="case-p08"]]\n[[a href="/1"]]a [[a_ href="/2"]]b[[/a]] c[[/a]]\n[[/div]]',
        '<div class="prev">\n<p>hi</p>\n</div>\n<div class="case-p08">\n<p><a href="/1">a</a> <a href="/2">b</a> c</p>\n</div>',
    ),
    (
        'ctrl-p06-standalone-scored',
        '[[a_ href="/1"]]a [[a href="/2"]]b[[/a]] c[[/a]]',
        '<p><a href="/1">a</a> <a href="/2">b</a> c</p>',
    ),
    (
        'ctrl-refcorr94-three-deep-midline',
        'x [[a href="/1"]]a [[a href="/2"]]b [[a href="/3"]]c[[/a]] d[[/a]] e[[/a]]',
        # REFCORR336 addendum: standalone live capture (refcorr336-05) supersedes
        # REFCORR94's cross-contaminated batch-page pin.
        '<p>x <a href="/1">a</a> <a href="/2">b</a> <a href="/3">c</a> d e</p>',
    ),
    (
        'ctrl-refcorr96-one-close',
        '[[a href="/A"]]x[[a href="/B"]]y[[/a]]',
        '<p><a href="/A">x[[a href=&quot;/B&quot;]]y</a></p>',
    ),
    (
        'ctrl-refcorr96-space-one-close',
        '[[a href="/A"]]x [[a href="/B"]]y[[/a]]',
        '<p><a href="/A">x [[a href=&quot;/B&quot;]]y</a></p>',
    ),
    (
        'ctrl-single-anchor',
        '[[a href="/A"]]x[[/a]]',
        '<p><a href="/A">x</a></p>',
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

    print(f'REFCORR99 anchor pins: {len(CASES) - len(failures)}/{len(CASES)} passed')
    for cid, want, actual in failures:
        print(f'  FAIL {cid}:\n    want: {want!r}\n    got:  {actual!r}')
    return 1 if failures else 0


if __name__ == '__main__':
    sys.exit(main())
