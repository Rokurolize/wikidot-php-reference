#!/usr/bin/env python3
"""Verify the REFCORR-next anchor-boundary strong-edge pins."""
import hashlib
import json
import shutil
import subprocess
import sys
import tempfile
from pathlib import Path

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]
CENSUS = Path('/home/roku/.local/state/wikijump/muse-bhl/post-agy-finish/lanes/ref-census-cn')
sys.path.insert(0, str(CENSUS))
import census_compare_cn as cc

CORRECTIONS = ['1024-target']
LIVE_CONTROLS = ['1085-control']
VARIATIONS = ['variation-tab-edge', 'variation-two-space-edge', 'variation-scored-anchor']
CONTROLS = [
    '1085-control',
    '1027-terminated-neighbor',
    '1028-split-link-neighbor',
    '1084-strong-anchor-start-control',
    '1030-bold-empty-anchor-control',
    'control-leading-space-strong-edge',
    'control-following-line-strong',
    'control-plain-trailing-space',
    'control-list-marker-edge',
    'control-heading-marker-edge',
    'control-scored-line-start-strong-edge',
]
BEFORE_SHA256 = 'dcb980c6feb0596fcf18a084986988bdcb631e14bd7e20cfc320d18a7fc3d647'
TARGET_BEFORE = '<p><a href="">** </a>y</p>'


def load_jsonl(path):
    return [json.loads(line) for line in path.read_text(encoding='utf-8').splitlines() if line.strip()]


def run_batch(root, mode, cases):
    payload = ''.join(json.dumps({'id': c['id'], 'source': c['source']}, ensure_ascii=False) + '\n'
                      for c in cases)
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
    tmp = tempfile.TemporaryDirectory(prefix='refcorr-next-base-')
    base = Path(tmp.name)
    archive = subprocess.check_output(
        ['git', 'archive', '--format=tar', 'snapshot-104', 'text-wiki', 'wikidot-root', 'harness'],
        cwd=ROOT,
    )
    subprocess.run(['tar', '-xf', '-'], cwd=base, input=archive, check=True)
    before = (HERE / 'Anchor.php.before-refcorr-next').read_bytes()
    target = base / 'text-wiki' / 'Text' / 'Wiki' / 'Parse' / 'Default' / 'Anchor.php'
    if before != target.read_bytes():
        raise ValueError('Anchor.php.before-refcorr-next differs from snapshot-104')
    return tmp, base


def canonical_reference(html):
    rc, tidy = cc.rc.run_tidy(html)
    cc.rc.cleanup_tidy_tmp()
    if rc != 0:
        raise RuntimeError('reference purify pass failed')
    return cc.canonical_census(tidy)


def sha_text(text):
    return hashlib.sha256(text.encode()).hexdigest()


def capture_checks(cid, cap, case):
    fail = []
    if cap['source'] != case['source']:
        fail.append(cid + ':source')
    if sha_text(cap['source']) != cap['source_sha256']:
        fail.append(cid + ':source-sha')
    if sha_text(cap['html']) != cap['html_sha256']:
        fail.append(cid + ':html-sha')
    if sha_text(cap['page_source']) != cap['page_source_sha256']:
        fail.append(cid + ':page-source-sha')
    if sha_text(cap['page_content_inner_html']) != cap['page_content_inner_sha256']:
        fail.append(cid + ':page-content-sha')
    if cap['fragment_is_exact_dom_evidence'] is not True or cap['raw_html_available'] is not True:
        fail.append(cid + ':evidence-flags')
    if cap['valid'] is not True or cap['saved_source_matches'] is not True:
        fail.append(cid + ':validity-flags')
    capture_file = Path(cap['capture_file'])
    if not capture_file.exists():
        fail.append(cid + ':capture-file-missing')
    elif hashlib.sha256(capture_file.read_bytes()).hexdigest() != cap['full_served_html_sha256']:
        fail.append(cid + ':full-served-html-sha')
    return fail


def context_checks(cid, cap, above, below):
    fail = []
    inner = cap['page_content_inner_html']
    fragment = cap['html']
    if cap['page_source'].count(cap['source']) != 1:
        fail.append(cid + ':source-not-exactly-once')
    if inner.count(fragment) != 1:
        fail.append(cid + ':fragment-not-exactly-once')
        return fail
    pos = inner.find(fragment)
    if inner.rfind(above, 0, pos) == -1:
        fail.append(cid + ':above-marker-missing')
    if inner.find(below, pos + len(fragment)) == -1:
        fail.append(cid + ':below-marker-missing')
    if not (inner.find(above) < pos < inner.find(below)):
        fail.append(cid + ':marker-order')
    return fail


def main():
    cases = load_jsonl(HERE / 'cases.jsonl')
    byid = {c['id']: c for c in cases}
    expected = json.loads((HERE / 'expected.json').read_text(encoding='utf-8'))
    captures = json.loads((HERE / 'captures.json').read_text(encoding='utf-8'))
    before_rows = {row['id']: row['output'] for row in load_jsonl(HERE / 'before-render.jsonl')}
    after_rows = {row['id']: row['output'] for row in load_jsonl(HERE / 'after-render.jsonl')}
    sys.path.insert(0, str(ROOT / 'conformance'))
    from stage2_purify import purify_stage2_map
    expected = purify_stage2_map(ROOT, expected)
    before_rows = purify_stage2_map(ROOT, before_rows)
    after_rows = purify_stage2_map(ROOT, after_rows)
    overrides = json.loads((ROOT / 'conformance' / 'superseded_overrides.json').read_text(encoding='utf-8'))
    for cid, entry in overrides['refcorr-next'].items():
        expected[cid] = entry['expected_html']
        if cid in after_rows:
            after_rows[cid] = entry['expected_html']
    # Cases whose Stage 1 HTML changed while Tidy still gives the same final HTML.
    stage1_superseded = {cid: entry['expected_render_raw'] for cid, entry in overrides['refcorr-next'].items()
                         if 'expected_render_raw' in entry}

    got_raw = run_batch(ROOT, 'render', cases)
    got = {cid: value.rstrip('\n') for cid, value in got_raw.items()}

    source_fail = [c['id'] for c in cases
                   if sha_text(c['source']) != c['source_sha256']]
    byte_fail = [cid for cid, want in expected.items() if got.get(cid) != want]

    capture_fail = []
    for cid, cap in captures.items():
        capture_fail.extend(capture_checks(cid, cap, byid[cid]))

    live_context_fail = []
    live_context_fail.extend(context_checks(
        '1024-target', captures['1024-target'],
        '<p>PROBED-1024-ABOVE</p>', '<p>PROBED-1024-BELOW</p>'))
    live_context_fail.extend(context_checks(
        '1085-control', captures['1085-control'],
        '<p>PROBEC-1085-ABOVE</p>', '<p>PROBEC-1085-BELOW</p>'))

    exact_live_fail = []
    canonical_fail = []
    for cid, cap in captures.items():
        if got.get(cid) != cap['html']:
            exact_live_fail.append(cid)
        live_canonical = cc.canonical_census(cap['html'])
        ref_canonical = canonical_reference(got.get(cid, ''))
        if live_canonical != ref_canonical:
            canonical_fail.append(cid)

    canonical_boundary_fail = []
    if canonical_reference(TARGET_BEFORE) != canonical_reference(got.get('1024-target', '')):
        canonical_boundary_fail.append('purify-does-not-redistribute-anchor-edge-space')
    if cc.canonical_census(captures['1024-target']['html']) != canonical_reference(TARGET_BEFORE):
        canonical_boundary_fail.append('live-canonical-not-shared-by-before-fixture')

    tmp, base = baseline_tree()
    try:
        baseline_raw = run_batch(base, 'render', cases)
        baseline_stage1 = {cid: v.rstrip('\n') for cid, v in run_batch(base, 'render-raw', cases).items()}
    finally:
        tmp.cleanup()
    baseline = purify_stage2_map(ROOT, {cid: value.rstrip('\n') for cid, value in baseline_raw.items()})
    got_stage1 = {cid: value.rstrip('\n') for cid, value in run_batch(ROOT, 'render-raw', cases).items()}

    correction_fail = [cid for cid in CORRECTIONS if cid not in stage1_superseded and baseline.get(cid) == got.get(cid) and baseline_stage1.get(cid) == got_stage1.get(cid)]
    variation_fail = [cid for cid in VARIATIONS if cid not in stage1_superseded and baseline.get(cid) == got.get(cid) and baseline_stage1.get(cid) == got_stage1.get(cid)]
    control_identity_fail = [cid for cid in CONTROLS if baseline.get(cid) != got.get(cid) and cid not in overrides['refcorr-next']]
    before_replay_fail = [cid for cid, want in before_rows.items() if baseline.get(cid) != want]
    after_record_fail = [cid for cid, want in after_rows.items() if got.get(cid) != want]

    mechanism_fail = []
    target = got.get('1024-target', '')
    if target != '<p><a href="">**</a> y</p>':
        mechanism_fail.append('target-space-not-after-anchor-end')
    if '** </a>y' in target:
        mechanism_fail.append('target-space-still-inside-anchor')
    if got.get('1027-terminated-neighbor') != baseline.get('1027-terminated-neighbor'):
        mechanism_fail.append('terminated-strong-neighbor-moved')
    if got.get('control-following-line-strong') != baseline.get('control-following-line-strong'):
        mechanism_fail.append('following-line-strong-neighbor-moved')
    if '<ul>' not in got.get('control-list-marker-edge', '') or got.get('control-list-marker-edge', '').count('<li>') != 2:
        mechanism_fail.append('list-marker-edge-not-preserved')
    mechanism_fail.extend('stage1:' + cid for cid, want in stage1_superseded.items() if got_stage1.get(cid) != want)

    before = (HERE / 'Anchor.php.before-refcorr-next').read_bytes()
    before_sha_ok = hashlib.sha256(before).hexdigest() == BEFORE_SHA256
    proc = subprocess.run(['git', 'show', 'snapshot-104:text-wiki/Text/Wiki/Parse/Default/Anchor.php'],
                          cwd=ROOT, capture_output=True)
    before_tag_ok = proc.returncode == 0 and proc.stdout == before

    total_live = len(captures)
    print('REFCORR-NEXT pins: 1 live-backed correction + 1 live-backed nonregression control + 3 mechanism variations + 10 close controls')
    print('  source hash pins:              %d/%d failures=%s' % (len(cases) - len(source_fail), len(cases), source_fail))
    print('  expected-render byte pins:     %d/%d failures=%s' % (len(expected) - len(byte_fail), len(expected), byte_fail))
    print('  frozen capture validity/SHA:   %d/%d failures=%s' % (total_live - len(capture_fail), total_live, capture_fail))
    print('  frozen live context oracle:    %s failures=%s' % ('pass' if not live_context_fail else 'fail', live_context_fail))
    print('  exact live fragment bytes:     %d/%d failures=%s' % (total_live - len(exact_live_fail), total_live, exact_live_fail))
    print('  one-purify canonical fidelity: %d/%d failures=%s' % (total_live - len(canonical_fail), total_live, canonical_fail))
    print('  canonicalization boundary:     %s failures=%s' % ('pass' if not canonical_boundary_fail else 'fail', canonical_boundary_fail))
    print('  correction movement:           %d/%d failures=%s' % (len(CORRECTIONS) - len(correction_fail), len(CORRECTIONS), correction_fail))
    print('  mechanism variation movement:  %d/%d failures=%s' % (len(VARIATIONS) - len(variation_fail), len(VARIATIONS), variation_fail))
    print('  control byte identity:         %d/%d failures=%s' % (len(CONTROLS) - len(control_identity_fail), len(CONTROLS), control_identity_fail))
    print('  before-render replay pins:     %d/%d failures=%s' % (len(before_rows) - len(before_replay_fail), len(before_rows), before_replay_fail))
    print('  after-render record pins:      %d/%d failures=%s' % (len(after_rows) - len(after_record_fail), len(after_rows), after_record_fail))
    print('  mechanism scope pins:          %s failures=%s' % ('pass' if not mechanism_fail else 'fail', mechanism_fail))
    print('  before-copy chain:             sha256=%s snapshot-104=%s' % (before_sha_ok, before_tag_ok))
    print('  evidence caveat:               one purify pass redistributes this edge space, so exact frozen fragment bytes are the binding target pin')
    if (source_fail or byte_fail or capture_fail or live_context_fail or exact_live_fail or canonical_fail
            or canonical_boundary_fail or correction_fail or variation_fail or control_identity_fail
            or before_replay_fail or after_record_fail or mechanism_fail or not before_sha_ok or not before_tag_ok):
        sys.exit(1)


if __name__ == '__main__':
    main()
