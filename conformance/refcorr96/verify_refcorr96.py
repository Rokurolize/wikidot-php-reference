#!/usr/bin/env python3
"""Verify REFCORR96 live-parity pins across snapshot-118 issues (#2554-#2595)."""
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
    'Anchor.parse.php.before-refcorr96': (
        'text-wiki/Text/Wiki/Parse/Default/Anchor.php',
        '32ecc71774a4d0351f65c3e11622c23d844e004e43e8ef3e11e15c86d578897c',
    ),
    'Html.parse.php.before-refcorr96': (
        'text-wiki/Text/Wiki/Parse/Default/Html.php',
        'ad88d0e817d9e851d50ad69f413259f546c45af2abd1c0bced6fbd8dc3495ec1',
    ),
    'Paragraph.parse.php.before-refcorr96': (
        'text-wiki/Text/Wiki/Parse/Default/Paragraph.php',
        'cf18af988ed54c1807bd57900b5f25def6c6e1b834c46ec310bd1337679b6a13',
    ),
    'Raw.parse.php.before-refcorr96': (
        'text-wiki/Text/Wiki/Parse/Default/Raw.php',
        'c35bc9dcd7deb7014127e65ccb34b01c608d4f43ba46ad4df507d1ea28c828a9',
    ),
    'Raw.render.php.before-refcorr96': (
        'text-wiki/Text/Wiki/Render/Xhtml/Raw.php',
        '8fbe056137478b93054a75aecb83fa6185000014c9b76036e78d6d822a72c594',
    ),
    'Span.parse.php.before-refcorr96': (
        'text-wiki/Text/Wiki/Parse/Default/Span.php',
        '6bf011e919761947d80e9fd65134967a8a3654f5648007bfc21eeea716fcccee',
    ),
    'Url.parse.php.before-refcorr96': (
        'text-wiki/Text/Wiki/Parse/Default/Url.php',
        'bb8cdab12563a4f20f25eefefae101bfd0aa60ccd1b2fb10a2df3bcb3c072970',
    ),
}


def load_jsonl(path):
    return [json.loads(line) for line in path.read_text(encoding='utf-8').splitlines() if line.strip()]


def norm_html(s):
    s = s.replace('\xa0', ' ').replace('&#160;', ' ')
    s = re.sub(r' id="toc\d+"', '', s)
    s = re.sub(r'src="[^"]*/html/([0-9a-f]{40})-\d+"', r'src="/html/\1-TOKEN"', s)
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
    tmp = tempfile.TemporaryDirectory(prefix='refcorr96-base-')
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

    # REFCORR136 (#234, live w41-s9-37) superseded i2595-raw-ht-lf-cr: live
    # Wikidot lets libtidy hoist decoded HT/LF/CR out of <span style="white-space: pre-wrap;">
    # and prune the resulting empty inline spans instead of preserving empty
    # pre-wrap spans. Keep captures.json, expected.json, before-render.jsonl,
    # and after-render.jsonl untouched as historical snapshot-118 provenance.
    SUPERSEDED_REFCORR136 = {
        'i2595-raw-ht-lf-cr': '<p></p>',
    }

    source_fail = [c['id'] for c in cases
                   if hashlib.sha256(c['source'].encode('utf-8')).hexdigest() != c['source_sha256']]
    byte_fail = [cid for cid, want in expected.items() if got.get(cid) != SUPERSEDED_REFCORR136.get(cid, want)]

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
        if cid not in SUPERSEDED_REFCORR136 and norm_html(got.get(cid, '')) != norm_html(cap['live_html']):
            capture_fail.append(cid + ':live-html-mismatch')

    tmp, base = baseline_tree()
    try:
        baseline_raw = run_batch(base, 'render', cases)
    finally:
        tmp.cleanup()
    baseline = {cid: value.rstrip('\n') for cid, value in baseline_raw.items()}

    correction_fail = [cid for cid in corrections if cid not in SUPERSEDED_REFCORR136 and baseline.get(cid) == got.get(cid)]
    control_identity_fail = [cid for cid in controls if baseline.get(cid) != got.get(cid)]
    before_replay_fail = [cid for cid, want in before_rows.items() if baseline.get(cid, '') != want]
    after_record_fail = [cid for cid, want in after_rows.items() if got.get(cid) != SUPERSEDED_REFCORR136.get(cid, want)]

    chain_fail = []
    for snap, (rel, want_sha) in RESTORE_MAP.items():
        snap_bytes = (HERE / snap).read_bytes()
        if hashlib.sha256(snap_bytes).hexdigest() != want_sha:
            chain_fail.append(snap + ':sha256')
        proc = subprocess.run(['git', 'show', f'snapshot-118:{rel}'], cwd=ROOT, capture_output=True)
        if proc.returncode != 0 or proc.stdout != snap_bytes:
            chain_fail.append(snap + ':snapshot-118')

    print(f'REFCORR96 pins: {len(corrections)} live-backed corrections + {len(controls)} nonregression controls')
    print(f'  source hash pins:             {len(cases) - len(source_fail)}/{len(cases)} failures={source_fail}')
    print(f'  expected-render byte pins:    {len(expected) - len(byte_fail)}/{len(expected)} failures={byte_fail}')
    print(f'  frozen evidence validity/SHA: {"pass" if not capture_fail else "fail"} failures={capture_fail}')
    print(f'  correction movement:          {len(corrections) - len(correction_fail)}/{len(corrections)} failures={correction_fail}')
    print(f'  control byte identity:        {len(controls) - len(control_identity_fail)}/{len(controls)} failures={control_identity_fail}')
    print(f'  before-render replay pins:    {len(before_rows) - len(before_replay_fail)}/{len(before_rows)} failures={before_replay_fail}')
    print(f'  after-render record pins:     {len(after_rows) - len(after_record_fail)}/{len(after_rows)} failures={after_record_fail}')
    print(f'  before-copy snapshot-118:     {len(RESTORE_MAP) - len(chain_fail)}/{len(RESTORE_MAP)} failures={chain_fail}')

    if (source_fail or byte_fail or capture_fail or correction_fail
            or control_identity_fail or before_replay_fail or after_record_fail
            or chain_fail):
        sys.exit(1)


if __name__ == '__main__':
    main()
