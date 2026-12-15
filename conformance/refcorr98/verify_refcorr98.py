#!/usr/bin/env python3
"""Verify REFCORR98 live-parity pins (W9 [88] Raw.php + W9 [68] Tabview.php)."""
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
    'Raw.parse.php.before-refcorr98': (
        'text-wiki/Text/Wiki/Parse/Default/Raw.php',
        '5b6c8dfc8fd0ea8a1f8a7100a7f20cd89c6f1ab51bd16483ef7324e259b3bcac',
    ),
    'Tabview.parse.php.before-refcorr98': (
        'text-wiki/Text/Wiki/Parse/Default/Tabview.php',
        '4d5dc0c3c6c53641b5e49cbb3272c9f9769a43ff3fcfc628c7440311911f7e8f',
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
    tmp = tempfile.TemporaryDirectory(prefix='refcorr98-base-')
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
        # REFCORR120: REFCORR98's appended space (and the leading space it
        # preserved through tidy) is not in its own saved live capture
        # (`class=&quot;x&quot; class=&quot;x&quot;\n<script`); map the historical
        # pin prefix to the live form (files stay untouched as provenance).
        s = s.replace(
            'class=&quot;x&quot; class=&quot;x&quot; \n'
            '<script type="text/javascript" src="/common--javascript/yahooui/element-beta-min.js"></script> \n',
            'class=&quot;x&quot; class=&quot;x&quot;\n')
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

    # Specific mechanism pins for REFCORR98:
    # 1. w9-88-raw-basic preserves trailing <br /> before </p>
    # 2. w9-68-tabview-p08-view-class: REFCORR120 supersedes REFCORR98's
    #    space claim — the saved live capture has no space before <script>
    got_stage1 = {cid: v.rstrip('\n') for cid, v in run_batch(ROOT, 'render-raw', cases).items()}
    mechanism_fail = []
    # REFCORR351 keeps the following empty Raw element through Stage 1.
    if '<span style="white-space: pre-wrap;">&gt;</span>@<br />\n<span style="white-space: pre-wrap;"></span></p>' not in got_stage1.get('w9-88-raw-basic', ''):
        mechanism_fail.append('w9-88-raw-basic:missing-trailing-br')
    if not got_stage1.get('w9-68-tabview-p08-view-class', '').startswith(' class=&quot;x&quot; class=&quot;x&quot;<script'):
        mechanism_fail.append('w9-68-tabview-p08-view-class:unexpected-space-before-script')

    tmp, base = baseline_tree()
    try:
        baseline_raw = run_batch(base, 'render', cases)
    finally:
        tmp.cleanup()
    baseline = {cid: value.rstrip('\n') for cid, value in baseline_raw.items()}

    # REFCORR120 reverts REFCORR98's only Tabview delta (the appended space;
    # the pre-REFCORR98 file echoes the attrs twice with no space), so for
    # w9-68 baseline == current is the expected post-correction state.
    superseded_by_120 = {'w9-68-tabview-p08-view-class'}
    correction_fail = [
        cid for cid in corrections
        if (baseline.get(cid) == got.get(cid)) != (cid in superseded_by_120)
    ]
    control_identity_fail = [cid for cid in controls if baseline.get(cid) != got.get(cid)]
    before_replay_fail = [cid for cid, want in before_rows.items() if baseline.get(cid, '') != _reconcile_tabview(want)]
    after_record_fail = [cid for cid, want in after_rows.items() if got.get(cid) != _reconcile_tabview(want)]

    chain_fail = []
    for snap, (rel, want_sha) in RESTORE_MAP.items():
        snap_bytes = (HERE / snap).read_bytes()
        if hashlib.sha256(snap_bytes).hexdigest() != want_sha:
            chain_fail.append(snap + ':sha256')
        proc = subprocess.run(['git', 'show', f'snapshot-121:{rel}'], cwd=ROOT, capture_output=True)
        if proc.returncode != 0 or proc.stdout != snap_bytes:
            chain_fail.append(snap + ':snapshot-121')

    print(f'REFCORR98 pins: {len(corrections)} live-backed corrections + {len(controls)} nonregression controls')
    print(f'  source hash pins:             {len(cases) - len(source_fail)}/{len(cases)} failures={source_fail}')
    print(f'  expected-render byte pins:    {len(expected) - len(byte_fail)}/{len(expected)} failures={byte_fail}')
    print(f'  frozen evidence validity/SHA: {"pass" if not capture_fail else "fail"} failures={capture_fail}')
    print(f'  mechanism pins:               {"pass" if not mechanism_fail else "fail"} failures={mechanism_fail}')
    print(f'  correction movement:          {len(corrections) - len(correction_fail)}/{len(corrections)} failures={correction_fail}')
    print(f'  control byte identity:        {len(controls) - len(control_identity_fail)}/{len(controls)} failures={control_identity_fail}')
    print(f'  before-render replay pins:    {len(before_rows) - len(before_replay_fail)}/{len(before_rows)} failures={before_replay_fail}')
    print(f'  after-render record pins:     {len(after_rows) - len(after_record_fail)}/{len(after_rows)} failures={after_record_fail}')
    print(f'  before-copy snapshot-121:     {len(RESTORE_MAP) - len(chain_fail)}/{len(RESTORE_MAP)} failures={chain_fail}')

    if (source_fail or byte_fail or capture_fail or mechanism_fail or correction_fail
            or control_identity_fail or before_replay_fail or after_record_fail
            or chain_fail):
        sys.exit(1)


if __name__ == '__main__':
    main()
