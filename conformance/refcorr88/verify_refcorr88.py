#!/usr/bin/env python3
"""Verify REFCORR88 live-blindspot pins (#2215-#2220, #2251)."""
import hashlib
import json
import re
import subprocess
import sys
from pathlib import Path

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]
# REFCORR410 removed the replay of the parser from before this round: it renders old source files that git keeps, and compares them with the present parser.

def load_jsonl(path):
    return [json.loads(line) for line in path.read_text(encoding='utf-8').splitlines() if line.strip()]


def run_batch(root, mode, cases):
    payload = ''.join(
        json.dumps({'id': c['id'], 'source': c['source']}, ensure_ascii=False) + '\n'
        for c in cases
    )
    proc = subprocess.run(['php', str(root / 'harness' / 'batch.php'), mode],
                          input=payload, text=True, capture_output=True, cwd=root, timeout=180)
    if proc.returncode:
        sys.stderr.write(proc.stderr)
        sys.exit(proc.returncode)
    out = {}
    for line in proc.stdout.splitlines():
        if line.strip():
            row = json.loads(line)
            out[row['id']] = row.get('output', '')
    return out


def main():
    cases = load_jsonl(HERE / 'cases.jsonl')
    byid = {c['id']: c for c in cases}
    corrections = [c['id'] for c in cases if c['role'] == 'correction']
    variations = [c['id'] for c in cases if c['role'] == 'variation']
    controls = [c['id'] for c in cases if c['role'] == 'control']
    expected = json.loads((HERE / 'expected.json').read_text(encoding='utf-8'))
    captures = json.loads((HERE / 'captures.json').read_text(encoding='utf-8'))
    after_rows = {row['id']: row['output'] for row in load_jsonl(HERE / 'after-render.jsonl')}
    sys.path.insert(0, str(ROOT / 'conformance'))
    from stage2_purify import purify_stage2_map
    expected = purify_stage2_map(ROOT, expected)
    after_rows = purify_stage2_map(ROOT, after_rows)

    got_raw = run_batch(ROOT, 'render', cases)
    got = {cid: value.rstrip('\n') for cid, value in got_raw.items()}
    tokens = run_batch(ROOT, 'tokens', cases)

    source_fail = [c['id'] for c in cases
                   if hashlib.sha256(c['source'].encode('utf-8')).hexdigest() != c['source_sha256']]
    # Tabview live-parity addendum: keep expected.json and after-render.jsonl untouched
    # as historical provenance and reconcile obsolete element-beta-min.js / IIFE wrapper.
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
    # REFCORR126 (#209): live Wikidot retains <p></p> for `@@@@ @@@@`,
    # matching expected.json and after-render.jsonl before bare libtidy.so.58 erasure.
    SUPERSEDED_REFCORR126 = {'ctrl-2251-rawpair-space': '<p></p>'}
    byte_fail = [cid for cid, want in expected.items()
                 if got.get(cid) != SUPERSEDED_REFCORR126.get(cid, _reconcile_tabview(want))]

    capture_fail = []
    if captures['provenance'].get('live_access_in_this_round') is not False:
        capture_fail.append('live_access_flag')
    for cid in corrections:
        cap = captures['cases'].get(cid)
        if not cap:
            capture_fail.append(cid + ':missing')
            continue
        if cap['source'] != byid[cid]['source']:
            capture_fail.append(cid + ':source')
        if hashlib.sha256(cap['source'].encode('utf-8')).hexdigest() != cap['source_sha256']:
            capture_fail.append(cid + ':source-sha')
        if hashlib.sha256(cap['live_html'].encode('utf-8')).hexdigest() != cap['live_html_sha256']:
            capture_fail.append(cid + ':live-html-sha')
        if cap.get('match_mode') == 'tab_panel_id_zero':
            panel_ids = re.findall(r'id="(wiki-tab-[^"]+)"', got.get(cid, ''))
            container_ids = re.findall(r'id="(wiki-tabview-[^"]+)"', got.get(cid, ''))
            if panel_ids != ['wiki-tab-0-0', 'wiki-tab-0-0'] or container_ids != ['wiki-tabview-0', 'wiki-tabview-1']:
                capture_fail.append(f'{cid}:tab-ids={panel_ids}/{container_ids}')
        else:
            if got.get(cid) != cap['live_html']:
                capture_fail.append(cid + ':live-html-mismatch')

    after_record_fail = [cid for cid, want in after_rows.items()
                         if got.get(cid) != SUPERSEDED_REFCORR126.get(cid, _reconcile_tabview(want))]

    mechanism_fail = []
    # 2215: &apos; and &CounterClockwiseContourIntegral; remain undecoded in Raw token text
    raw_toks = [v[1] for v in json.loads(tokens['2215-raw-html401-entities']).values()
                if isinstance(v, list) and v[0] == 'Raw']
    if not raw_toks or '&apos;' not in raw_toks[0].get('text', '') or '&CounterClockwiseContourIntegral;' not in raw_toks[0].get('text', ''):
        mechanism_fail.append(f'2215-raw-token={raw_toks}')
    # 2219: blank-line-only module body leaves module_body empty
    mod_toks = [v[1] for v in json.loads(tokens['2219-module-blank-line-body']).values()
                if isinstance(v, list) and v[0] == 'Module']
    if not mod_toks or mod_toks[0].get('module_body') != '':
        mechanism_fail.append(f'2219-module-token={mod_toks}')
    # 2220: two-tabview variation emits wiki-tab-0-0/0-1 for both tabviews
    var_panels = re.findall(r'id="(wiki-tab-[^"]+)"', got.get('var-2220-two-tabviews-two-tabs', ''))
    if var_panels != ['wiki-tab-0-0', 'wiki-tab-0-1', 'wiki-tab-0-0', 'wiki-tab-0-1']:
        mechanism_fail.append(f'2220-var-panels={var_panels}')
    # 2251: control rawpair keeps <p></p> in Stage-2 render while empty inline constructs drop it
    if got.get('ctrl-2251-rawpair-space') != '<p></p>':
        mechanism_fail.append(f'2251-rawpair-control={got.get("ctrl-2251-rawpair-space")!r}')

    print(f'REFCORR88 pins: {len(corrections)} live-backed corrections + {len(variations)} mechanism variations + {len(controls)} nonregression controls')
    print(f'  source hash pins:             {len(cases) - len(source_fail)}/{len(cases)} failures={source_fail}')
    print(f'  expected-render byte pins:    {len(expected) - len(byte_fail)}/{len(expected)} failures={byte_fail}')
    print(f'  frozen evidence validity/SHA: {"pass" if not capture_fail else "fail"} failures={capture_fail}')
    print(f'  after-render record pins:     {len(after_rows) - len(after_record_fail)}/{len(after_rows)} failures={after_record_fail}')
    print(f'  token mechanism pins:         {"pass" if not mechanism_fail else "fail"} failures={mechanism_fail}')

    if source_fail or byte_fail or capture_fail or after_record_fail or mechanism_fail:
        sys.exit(1)


if __name__ == '__main__':
    main()
