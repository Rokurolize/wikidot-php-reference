#!/usr/bin/env python3
"""Verify REFCORR99 live-parity pins (#2633 Url.php + #2634 Freelink.php)."""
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
    'Url.render.php.before-refcorr99': (
        'text-wiki/Text/Wiki/Render/Xhtml/Url.php',
        'a347bb5d0d725796e6fffe83b4e435067003da0adf66cd5797e38dbbfa2cfeba',
    ),
    'Freelink.render.php.before-refcorr99': (
        'text-wiki/Text/Wiki/Render/Xhtml/Freelink.php',
        'ea083eab829164956e829948f6a4c65529eead476c74d79abb23b4366e91a7c7',
    ),
}


def load_jsonl(path):
    return [json.loads(line) for line in path.read_text(encoding='utf-8').splitlines() if line.strip()]


def norm_html(s):
    s = s.replace('\xa0', ' ').replace('&#160;', ' ')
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
    tmp = tempfile.TemporaryDirectory(prefix='refcorr99-base-')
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
    variations = [c['id'] for c in cases if c['role'] == 'variation']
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
    byte_fail = [cid for cid, want in expected.items() if got.get(cid) != want]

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
        if norm_html(got.get(cid, '')) != norm_html(cap['live_html']):
            capture_fail.append(cid + ':live-html-mismatch')

    mechanism_fail = []
    p01_out = got.get('y8-p01-url-descr-backslash', '')
    if '<a href="http://example.com/a/b/c" target="_blank">star-bs</a>' not in p01_out:
        mechanism_fail.append('y8-p01:star-descr-href')
    if '<a href="http://example.com/a/b/c">plain-bs</a>' not in p01_out:
        mechanism_fail.append('y8-p01:plain-descr-href')
    if '<a href="http://example.com/a/b/c">http://example.com/a\\b\\c</a>' not in p01_out:
        mechanism_fail.append('y8-p01:inline-text-raw-backslash')
    p09_out = got.get('y8-p09-freelink-whitespace-frag', '')
    if '<a class="newpage" href="/page#%20frag">page</a>' not in p09_out:
        mechanism_fail.append('y8-p09:collapsed-percent20-frag')
    if '<a class="newpage" href="/page#foo%20bar">Label</a>' not in got.get('var-freelink-multi-space-mid-frag', ''):
        mechanism_fail.append('var-freelink:mid-frag-collapse')

    tmp, base = baseline_tree()
    try:
        baseline_raw = run_batch(base, 'render', cases)
        baseline_stage1 = {cid: v.rstrip('\n') for cid, v in run_batch(base, 'render-raw', cases).items()}
    finally:
        tmp.cleanup()
    baseline = {cid: value.rstrip('\n') for cid, value in baseline_raw.items()}
    got_stage1 = {cid: value.rstrip('\n') for cid, value in run_batch(ROOT, 'render-raw', cases).items()}

    correction_fail = [cid for cid in corrections if baseline.get(cid) == got.get(cid) and baseline_stage1.get(cid) == got_stage1.get(cid)]
    variation_fail = [cid for cid in variations if baseline.get(cid) == got.get(cid) and baseline_stage1.get(cid) == got_stage1.get(cid)]
    control_identity_fail = [cid for cid in controls if baseline.get(cid) != got.get(cid)]
    before_replay_fail = [cid for cid, want in before_rows.items() if baseline.get(cid, '') != want]
    after_record_fail = [cid for cid, want in after_rows.items() if got.get(cid) != want]

    chain_fail = []
    for snap, (rel, want_sha) in RESTORE_MAP.items():
        snap_bytes = (HERE / snap).read_bytes()
        if hashlib.sha256(snap_bytes).hexdigest() != want_sha:
            chain_fail.append(snap + ':sha256')
        proc = subprocess.run(['git', 'show', f'snapshot-122:{rel}'], cwd=ROOT, capture_output=True)
        if proc.returncode != 0 or proc.stdout != snap_bytes:
            chain_fail.append(snap + ':snapshot-122')

    print(f'REFCORR99 pins: {len(corrections)} live-backed corrections + {len(variations)} variation + {len(controls)} nonregression controls')
    print(f'  source hash pins:             {len(cases) - len(source_fail)}/{len(cases)} failures={source_fail}')
    print(f'  expected-render byte pins:    {len(expected) - len(byte_fail)}/{len(expected)} failures={byte_fail}')
    print(f'  frozen evidence validity/SHA: {"pass" if not capture_fail else "fail"} failures={capture_fail}')
    print(f'  mechanism pins:               {"pass" if not mechanism_fail else "fail"} failures={mechanism_fail}')
    print(f'  correction movement:          {len(corrections) - len(correction_fail)}/{len(corrections)} failures={correction_fail}')
    print(f'  variation movement:           {len(variations) - len(variation_fail)}/{len(variations)} failures={variation_fail}')
    print(f'  control byte identity:        {len(controls) - len(control_identity_fail)}/{len(controls)} failures={control_identity_fail}')
    print(f'  before-render replay pins:    {len(before_rows) - len(before_replay_fail)}/{len(before_rows)} failures={before_replay_fail}')
    print(f'  after-render record pins:     {len(after_rows) - len(after_record_fail)}/{len(after_rows)} failures={after_record_fail}')
    print(f'  before-copy snapshot-122:     {len(RESTORE_MAP) - len(chain_fail)}/{len(RESTORE_MAP)} failures={chain_fail}')

    if (source_fail or byte_fail or capture_fail or mechanism_fail or correction_fail
            or variation_fail or control_identity_fail or before_replay_fail
            or after_record_fail or chain_fail):
        sys.exit(1)


if __name__ == '__main__':
    main()
