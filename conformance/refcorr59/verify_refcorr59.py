#!/usr/bin/env python3
import json
import re
import subprocess
import sys
from pathlib import Path

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]
CENSUS = Path('/home/roku/.local/state/wikijump/muse-bhl/post-agy-finish/lanes/ref-census-cn')
sys.path.insert(0, str(CENSUS))
import census_compare_cn as cc


def main():
    cases = [json.loads(l) for l in (HERE / 'cases.jsonl').read_text(encoding='utf-8').splitlines() if l.strip()]
    expected = json.loads((HERE / 'expected.json').read_text(encoding='utf-8'))
    sys.path.insert(0, str((ROOT) / 'conformance'))
    from stage2_purify import purify_stage2_map
    expected = purify_stage2_map(ROOT, expected)
    captures = json.loads((HERE / 'captures.json').read_text(encoding='utf-8'))
    payload = ''.join(json.dumps({'id': c['id'], 'source': c['source']}, ensure_ascii=False) + '\n' for c in cases)
    proc = subprocess.run(['php', str(ROOT / 'harness' / 'batch.php'), 'render'], input=payload, text=True, capture_output=True, cwd=ROOT, timeout=300)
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
    # that every tabview emits id="wiki-tab-0-<tabId>". Keep expected.json
    # untouched as historical provenance and reconcile the two tab matrices here.
    # Tabview live-parity addendum: reconcile obsolete element-beta-min.js and IIFE wrapper.
    def _reconcile_tabview(s):
        s = re.sub(r'<script type="text/javascript" src="/common--javascript/yahooui/element-beta-min\.js"></script> ?\n', '', s)
        return re.sub(
            r'\(function\(\)\{\n(\t|        )var tabView(\w+) = new YAHOO\.widget\.TabView\(\'wiki-tabview-\2\'\);\n\}\)\(\);',
            lambda m: (
                f'OZONE.dom.onDomReady(function(){{\n{m.group(1)}var tabView{m.group(2)} = new YAHOO.widget.TabView(\'wiki-tabview-{m.group(2)}\');\n'
                f'{m.group(1) * 2}}}, "dummy-ondomready-block");\n{m.group(1)}'
            ),
            s,
        )
    SUPERSEDED_REFCORR88_TABS = {'tab-empty-fragment-matrix', 'tab-empty-fragment-matrix-round2'}
    for cid, want in expected.items():
        effective_want = (
            _reconcile_tabview(re.sub(r'id="wiki-tab-\d+-(\d+)"', r'id="wiki-tab-0-\1"', want))
            if cid in SUPERSEDED_REFCORR88_TABS else want
        )
        if got.get(cid) != effective_want:
            byte_fail.append(cid)
        if cc.canonical_census(got.get(cid, '')) != cc.canonical_census(captures[cid]['html']):
            live_fail.append(cid)
    print('REFCORR59 pins: %d grouped matrix pins checked' % len(expected))
    print('  expected-render byte pins: %d/%d  failures=%s' % (len(expected) - len(byte_fail), len(expected), byte_fail))
    print('  live canonical fidelity:   %d/%d  failures=%s' % (len(expected) - len(live_fail), len(expected), live_fail))
    if byte_fail or live_fail:
        sys.exit(1)


if __name__ == '__main__':
    main()
