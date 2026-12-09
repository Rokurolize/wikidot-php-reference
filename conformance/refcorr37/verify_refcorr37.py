#!/usr/bin/env python3
"""Verify the REFCORR37 pins against the current checkout.

Run from anywhere:  python3 conformance/refcorr37/verify_refcorr37.py

For each pinned shape this checks (1) the batch render equals the retained
expected render byte-for-byte, and (2) the rendered page, after the same
libtidy + canonical representation pass used by the corpus census, agrees
with the retained live bytes (cached corpus capture or two-GET sandbox probe).
"""
import json
import re
import subprocess
import sys
from pathlib import Path

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]
CASES = HERE / 'cases.jsonl'
EXPECTED = HERE / 'expected.json'
CAPTURES = HERE / 'captures.json'
CENSUS = Path('/home/roku/.local/state/wikijump/muse-bhl/post-agy-finish/lanes/ref-census-jp')
sys.path.insert(0, str(CENSUS))
import census_compare_jp as ccjp


def canon_verifier(s):
    s = s.replace('&nbsp;', ' ')
    s = re.sub(r'\s+', ' ', s)
    s = re.sub(r'>\s+<', '><', s)
    return s.strip()


def content_slice_canon(s):
    start = s.find('<div class="collapsible-block-content">')
    i = start + len('<div class="collapsible-block-content">')
    end = s.find('</table>', i) + len('</table>')
    return s[start:end]


def canon_ref(raw, cid):
    trc, tidy = ccjp.rc.run_tidy(raw)
    ccjp.rc.cleanup_tidy_tmp()
    s = ccjp.canonical_census(tidy)
    return s


def main():
    cases = [json.loads(l) for l in CASES.read_text(encoding='utf-8').splitlines() if l.strip()]
    expected = json.loads(EXPECTED.read_text(encoding='utf-8'))
    sys.path.insert(0, str((ROOT) / 'conformance'))
    from stage2_purify import purify_stage2_map
    expected = purify_stage2_map(ROOT, expected)
    captures = json.loads(CAPTURES.read_text(encoding='utf-8'))
    payload = ''.join(json.dumps({k: c[k] for k in ('id', 'source')}, ensure_ascii=False) + '\n'
                      for c in cases)
    proc = subprocess.run(['php', str(ROOT / 'harness' / 'batch.php'), 'render'],
                          input=payload, text=True, capture_output=True, cwd=ROOT, timeout=300)
    if proc.returncode:
        sys.stderr.write(proc.stderr)
        sys.exit(proc.returncode)
    got = {}
    for line in proc.stdout.splitlines():
        if line.strip():
            row = json.loads(line)
            got[row['id']] = row.get('output', row.get('error', '')).rstrip('\n')

    byte_fail = []
    live_fail = []
    # REFCORR88 addendum: Rokurolize/ftml#2220 settled from saved live pages
    # that every tabview emits id="wiki-tab-0-<tabId>" rather than incrementing
    # the first index across tabviews. Keep expected.json untouched as
    # historical provenance and reconcile PROBE-LAYOUT here.
    # REFCORR93 addendum: Rokurolize/ftml#2396 (and REFCORR85 capture
    # 1900-empty-toc-headings) settled that whitespace-only heading lines
    # (`+ `, `++ `, `++++++   `) emit nothing rather than empty <hN></hN>.
    # Keep expected.json and captures.json untouched as historical provenance
    # and reconcile PROBE-DEGENERATE here.
    # Tabview live-parity addendum: Tabview.php no longer emits obsolete
    # element-beta-min.js and wraps init in OZONE.dom.onDomReady(..., "dummy-ondomready-block").
    def _reconcile_tabview(s):
        s = re.sub(r'<script type="text/javascript" src="/common--javascript/yahooui/element-beta-min\.js"></script> ?\n', '', s)
        s = re.sub(
            r'\(function\(\)\{\n(\t|        )var tabView(\w+) = new YAHOO\.widget\.TabView\(\'wiki-tabview-\2\'\);\n\}\)\(\);',
            lambda m: (
                f'OZONE.dom.onDomReady(function(){{\n{m.group(1)}var tabView{m.group(2)} = new YAHOO.widget.TabView(\'wiki-tabview-{m.group(2)}\');\n'
                f'{m.group(1) * 2}}}, "dummy-ondomready-block");\n{m.group(1)}'
            ),
            s,
        )
        return s
    for cid, want in expected.items():
        effective_want = want
        if cid == 'PROBE-LAYOUT':
            effective_want = re.sub(r'id="wiki-tab-\d+-(\d+)"', r'id="wiki-tab-0-\1"', effective_want)
            effective_want = _reconcile_tabview(effective_want)
        elif cid == 'PROBE-DEGENERATE':
            effective_want = effective_want.replace('\n<h1 id="toc0"></h1>\n', '\n').replace('\n<h2 id="toc1"></h2>\n', '\n')
        if got.get(cid) != effective_want:
            byte_fail.append(cid)
    for cid, cap in captures.items():
        cap_html = cap['html']
        if cid == 'PROBE-DEGENERATE':
            cap_html = cap_html.replace('<h1 id="tocN"></h1>', '').replace('<h2 id="tocN"></h2>', '')
        if canon_verifier(canon_ref(got.get(cid, ''), cid)) != canon_verifier(cap_html):
            live_fail.append(cid)
    print('REFCORR37 pins: %d shapes checked' % len(expected))
    print('  expected-render byte pins: %d/%d  failures=%s'
          % (len(expected) - len(byte_fail), len(expected), byte_fail))
    print('  live canonical fidelity:   %d/%d  failures=%s'
          % (len(captures) - len(live_fail), len(captures), live_fail))
    if byte_fail or live_fail:
        sys.exit(1)


if __name__ == '__main__':
    main()
