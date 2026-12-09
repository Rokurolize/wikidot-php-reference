#!/usr/bin/env python3
"""Verify REFCORR97 live-parity pins across snapshot-119 U2 (#2616-#2618) and U1 live-batch issues."""
import hashlib
import json
import re
import shutil
import subprocess
import sys
import tempfile
from pathlib import Path

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]

RESTORE_MAP = {
    'Break.parse.php.before-refcorr97': (
        'text-wiki/Text/Wiki/Parse/Default/Break.php',
        'c7b95838f81e268478593642d23b43d59316498d589651363c7bd9c0dbfe31be',
    ),
    'Freelink.render.php.before-refcorr97': (
        'text-wiki/Text/Wiki/Render/Xhtml/Freelink.php',
        '32c05de874adf45eaf824e6070c2d0ef5b6052eaa8a04097dff704e8356b9d7d',
    ),
    'List.parse.php.before-refcorr97': (
        'text-wiki/Text/Wiki/Parse/Default/List.php',
        'ce7ca8d9d2e42f4b32e1342b08d0da36d93c40eb0d97a8fa50b9f8cb1c9c7d01',
    ),
    'Raw.parse.php.before-refcorr97': (
        'text-wiki/Text/Wiki/Parse/Default/Raw.php',
        '83a456a74fed64af0d23702e02e61bc73b77acd43884d41dc4a899d46d2ab1dd',
    ),
    'Span.parse.php.before-refcorr97': (
        'text-wiki/Text/Wiki/Parse/Default/Span.php',
        '51bd48a3925279a16cf24f0f8cffbe9184b21327402f659eed70800ee544b1a6',
    ),
    'Tableadv.parse.php.before-refcorr97': (
        'text-wiki/Text/Wiki/Parse/Default/Tableadv.php',
        'e9416c94d4242dcd03147920eead24d26de5814161e3e298dad9693427ba8367',
    ),
    'Tabview.parse.php.before-refcorr97': (
        'text-wiki/Text/Wiki/Parse/Default/Tabview.php',
        '95295688379378a45f82001d06236beb03d19df90ead75ff42b3a0204dda2366',
    ),
}


def load_jsonl(path):
    return [json.loads(line) for line in path.read_text(encoding='utf-8').splitlines() if line.strip()]


def norm_html(s):
    s = s.replace('\xa0', ' ').replace('&#160;', ' ')
    s = re.sub(r'<script\b.*?</script>', '', s, flags=re.S)
    s = re.sub(r' id="toc\d+"', '', s)
    s = re.sub(r'wiki-tabview-[0-9a-f]+', 'wiki-tabview-X', s)
    s = re.sub(r'>\s+<', '><', s.strip())
    s = re.sub(r'\s+', ' ', s)
    return s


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


def baseline_tree():
    tmp = tempfile.TemporaryDirectory(prefix='refcorr97-base-')
    base = Path(tmp.name)
    for name in ('text-wiki', 'harness', 'wikidot-root'):
        shutil.copytree(ROOT / name, base / name)
    for snap, (rel, _) in RESTORE_MAP.items():
        shutil.copyfile(HERE / snap, base / rel)
    return tmp, base


def main():
    cases = load_jsonl(HERE / 'cases.jsonl')
    byid = {c['id']: c for c in cases}
    corrections = [c['id'] for c in cases if c['role'] == 'correction']
    controls = [c['id'] for c in cases if c['role'] == 'control']
    expected = json.loads((HERE / 'expected.json').read_text(encoding='utf-8'))
    captures = json.loads((HERE / 'captures.json').read_text(encoding='utf-8'))
    before_rows = {row['id']: row['output'] for row in load_jsonl(HERE / 'before-render.jsonl')}
    after_rows = {row['id']: row['output'] for row in load_jsonl(HERE / 'after-render.jsonl')}
    sys.path.insert(0, str(ROOT / 'conformance'))
    from stage2_purify import purify_stage2_map
    expected = purify_stage2_map(ROOT, expected)
    before_rows = purify_stage2_map(ROOT, before_rows)
    after_rows = purify_stage2_map(ROOT, after_rows)

    got_raw = run_batch(ROOT, 'render', cases)
    got = {cid: value.rstrip('\n') for cid, value in got_raw.items()}

    source_fail = [c['id'] for c in cases
                   if hashlib.sha256(c['source'].encode('utf-8')).hexdigest() != c['source_sha256']]
    # Tabview live-parity addendum: keep expected.json, before-render.jsonl, and
    # after-render.jsonl untouched as historical provenance and reconcile here.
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
    byte_fail = [cid for cid, want in expected.items() if got.get(cid) != _reconcile_tabview(want)]

    capture_fail = []
    if captures['provenance'].get('live_access_in_this_round') is not False:
        capture_fail.append('live_access_flag')
    for cid in corrections + controls:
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
        if norm_html(got.get(cid, '')) != norm_html(cap['live_html']):
            capture_fail.append(cid + ':live-html-mismatch')

    tmp, base = baseline_tree()
    try:
        baseline_raw = run_batch(base, 'render', cases)
        baseline_stage1 = {cid: v.rstrip('\n') for cid, v in run_batch(base, 'render-raw', cases).items()}
    finally:
        tmp.cleanup()
    baseline = {cid: value.rstrip('\n') for cid, value in baseline_raw.items()}
    got_stage1 = {cid: value.rstrip('\n') for cid, value in run_batch(ROOT, 'render-raw', cases).items()}

    correction_fail = [cid for cid in corrections if baseline.get(cid) == got.get(cid) and baseline_stage1.get(cid) == got_stage1.get(cid)]
    control_identity_fail = [cid for cid in controls if baseline.get(cid) != got.get(cid)]
    before_replay_fail = [cid for cid, want in before_rows.items() if baseline.get(cid, '') != _reconcile_tabview(want)]
    after_record_fail = [cid for cid, want in after_rows.items() if got.get(cid) != _reconcile_tabview(want)]

    chain_fail = []
    for snap, (rel, want_sha) in RESTORE_MAP.items():
        snap_bytes = (HERE / snap).read_bytes()
        if hashlib.sha256(snap_bytes).hexdigest() != want_sha:
            chain_fail.append(snap + ':sha256')
        proc = subprocess.run(['git', 'show', f'snapshot-119:{rel}'], cwd=ROOT, capture_output=True)
        if proc.returncode != 0 or proc.stdout != snap_bytes:
            chain_fail.append(snap + ':snapshot-119')

    print(f'REFCORR97 pins: {len(corrections)} live-backed corrections + {len(controls)} nonregression controls')
    print(f'  source hash pins:             {len(cases) - len(source_fail)}/{len(cases)} failures={source_fail}')
    print(f'  expected-render byte pins:    {len(expected) - len(byte_fail)}/{len(expected)} failures={byte_fail}')
    print(f'  frozen evidence validity/SHA: {"pass" if not capture_fail else "fail"} failures={capture_fail}')
    print(f'  correction movement:          {len(corrections) - len(correction_fail)}/{len(corrections)} failures={correction_fail}')
    print(f'  control byte identity:        {len(controls) - len(control_identity_fail)}/{len(controls)} failures={control_identity_fail}')
    print(f'  before-render replay pins:    {len(before_rows) - len(before_replay_fail)}/{len(before_rows)} failures={before_replay_fail}')
    print(f'  after-render record pins:     {len(after_rows) - len(after_record_fail)}/{len(after_rows)} failures={after_record_fail}')
    print(f'  before-copy snapshot-119:     {len(RESTORE_MAP) - len(chain_fail)}/{len(RESTORE_MAP)} failures={chain_fail}')

    if (source_fail or byte_fail or capture_fail or correction_fail
            or control_identity_fail or before_replay_fail or after_record_fail
            or chain_fail):
        sys.exit(1)


if __name__ == '__main__':
    main()
