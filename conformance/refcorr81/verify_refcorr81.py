#!/usr/bin/env python3
"""Verify the REFCORR81 Raw-residue angle-raw segmentation pins."""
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

CORRECTIONS = ['1092', '1098', '1101-b']
CLOSURE = '1101-a'
G2_CONTROLS = ['g2-1094', 'g2-1105']
SCOPE_CONTROLS = [
    'control-doubleat-outside', 'control-at4-inside', 'control-refcorr37-surplus',
    'control-raw-adjacent', 'control-cancel-no-angle', 'control-valid-run2-overlap',
    'control-valid-run3-overlap', 'control-incomplete-angle',
]
VARIATIONS = [
    'variation-unowned-run2', 'variation-unowned-run3', 'variation-unowned-run4',
    'variation-close4-angle',
]
BEFORE_SHA256 = '82e406e8da2beb7e99e9fe82de51cee39f3bab153fafbbf459f510f66c76760a'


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
    tmp = tempfile.TemporaryDirectory(prefix='refcorr81-base-')
    base = Path(tmp.name)
    for name in ('text-wiki', 'harness', 'wikidot-root'):
        shutil.copytree(ROOT / name, base / name)
    shutil.copyfile(HERE / 'Raw.php.before-refcorr81',
                    base / 'text-wiki' / 'Text' / 'Wiki' / 'Parse' / 'Default' / 'Raw.php')
    return tmp, base


def canonical_reference(html):
    rc, tidy = cc.rc.run_tidy(html)
    cc.rc.cleanup_tidy_tmp()
    if rc != 0:
        raise RuntimeError('reference purify pass failed')
    return cc.canonical_census(tidy)


def token_rows(raw):
    return list(json.loads(raw).values())


def raw_tokens(raw):
    return [tok for tok in token_rows(raw) if tok[0] == 'Raw']


def main():
    cases = load_jsonl(HERE / 'cases.jsonl')
    byid = {c['id']: c for c in cases}
    expected = json.loads((HERE / 'expected.json').read_text(encoding='utf-8'))
    captures = json.loads((HERE / 'captures.json').read_text(encoding='utf-8'))
    before_rows = {row['id']: row['output'] for row in load_jsonl(HERE / 'before-render.jsonl')}
    after_rows = {row['id']: row['output'] for row in load_jsonl(HERE / 'after-render.jsonl')}

    got_raw = run_batch(ROOT, 'render', cases)
    got = {cid: value.rstrip('\n') for cid, value in got_raw.items()}
    tokens = run_batch(ROOT, 'tokens', cases)

    source_fail = [c['id'] for c in cases
                   if hashlib.sha256(c['source'].encode()).hexdigest() != c['source_sha256']]
    # REFCORR85 addendum: control-doubleat-outside (`@@foo @<x>@ bar@@`) was
    # superseded by 1901-double-at-containing-complete-angle-raw (live discards
    # a double-at raw containing a complete angle raw, emitting "" and 0 tokens).
    SUPERSEDED_REFCORR85 = {'control-doubleat-outside': ''}
    # REFCORR140 (#250) addendum: synthetic scope controls
    # control-valid-run2-overlap (`@@<<>>@@`) and control-valid-run3-overlap
    # (`@@@<<>>@@`) were superseded by live-verified issue #250 (`@<...>@`
    # takes precedence over `@@...@@` even when $run is 2 or 3 and a later
    # `@@` exists on the line).
    SUPERSEDED_REFCORR140 = {
        'control-valid-run2-overlap': '<p>@<span style="white-space: pre-wrap;">&lt;&gt;</span>@</p>',
        'control-valid-run3-overlap': '<p>@@<span style="white-space: pre-wrap;">&lt;&gt;</span>@</p>',
    }
    SUPERSEDED = {**SUPERSEDED_REFCORR85, **SUPERSEDED_REFCORR140}
    byte_fail = [cid for cid, want in expected.items()
                 if got.get(cid) != SUPERSEDED.get(cid, want)]

    capture_fail = []
    for cid, cap in captures.items():
        case = byid[cid]
        if cap['source'] != case['source']:
            capture_fail.append(cid + ':source')
        if hashlib.sha256(cap['source'].encode()).hexdigest() != cap['source_sha256']:
            capture_fail.append(cid + ':source-sha')
        if hashlib.sha256(cap['html'].encode()).hexdigest() != cap['html_sha256']:
            capture_fail.append(cid + ':html-sha')
        if cap['full_outerhtml_sha256'] != '98c390f4b33744d7e7dfa272913c7aa6e72886eb905f5b7757d9e37b253450d1':
            capture_fail.append(cid + ':outerhtml-sha')
        if cap['fragment_is_exact_dom_evidence'] is not True:
            capture_fail.append(cid + ':fragment-flag')

    canonical_fail = []
    exact_live_fail = []
    for cid, cap in captures.items():
        if got.get(cid) != cap['html']:
            exact_live_fail.append(cid)
        live_canonical = cc.canonical_census(cap['html'])
        ref_canonical = canonical_reference(got.get(cid, ''))
        if live_canonical != ref_canonical:
            canonical_fail.append(cid)

    tmp, base = baseline_tree()
    try:
        baseline_raw = run_batch(base, 'render', cases)
    finally:
        tmp.cleanup()
    baseline = {cid: value.rstrip('\n') for cid, value in baseline_raw.items()}

    correction_fail = [cid for cid in CORRECTIONS if baseline.get(cid) == got_raw.get(cid)]
    closure_fail = []
    if baseline.get(CLOSURE) != got.get(CLOSURE) or got.get(CLOSURE) != captures[CLOSURE]['html']:
        closure_fail.append(CLOSURE)
    if captures[CLOSURE]['pin_kind'] != 'measurement-closure':
        closure_fail.append(CLOSURE + ':kind')

    unchanged_ids = G2_CONTROLS + SCOPE_CONTROLS
    control_identity_fail = [cid for cid in unchanged_ids
                             if cid not in SUPERSEDED and baseline.get(cid) != got.get(cid)]
    variation_movement_fail = [cid for cid in VARIATIONS if baseline.get(cid) == got_raw.get(cid)]
    before_replay_fail = [cid for cid, want in before_rows.items() if baseline.get(cid) != want]
    after_record_fail = [cid for cid, want in after_rows.items() if got.get(cid) != want]

    mechanism_fail = []
    for cid in CORRECTIONS + [CLOSURE]:
        raws = raw_tokens(tokens[cid])
        if sum(1 for tok in raws if tok[1].get('angle') is True and tok[1].get('text') == '<>') != 1:
            mechanism_fail.append(cid + ':missing-angle-raw')
    if len(raw_tokens(tokens['1092'])) != 2 or raw_tokens(tokens['1092'])[0][1].get('text') != 'x':
        mechanism_fail.append('1092:x-then-angle-pairing')
    if any(tok[1].get('text') == '' for tok in raw_tokens(tokens['1098'])):
        mechanism_fail.append('1098:empty-owner-leak')
    if len(raw_tokens(tokens['control-doubleat-outside'])) != 0:
        mechanism_fail.append('control:doubleat-ownership')
    # REFCORR140 (#250) addendum: control-valid-run2-overlap (`@@<<>>@@`) now
    # resolves the glued `@<<>>@` angle raw (`<>`, angle=True) between literal `@`.
    rt = raw_tokens(tokens['control-valid-run2-overlap'])
    if len(rt) != 1 or rt[0][1].get('text') != '<>' or rt[0][1].get('angle') is not True:
        mechanism_fail.append('control:valid-run2-double-raw')
    vt = raw_tokens(tokens['variation-close4-angle'])
    if len(vt) != 2 or vt[0][1].get('text') != 'x' or vt[1][1].get('text') != 'z' or vt[1][1].get('angle') is not True:
        mechanism_fail.append('variation:close4-angle-pairing')

    before = (HERE / 'Raw.php.before-refcorr81').read_bytes()
    before_sha_ok = hashlib.sha256(before).hexdigest() == BEFORE_SHA256
    proc = subprocess.run(['git', 'show', 'snapshot-102:text-wiki/Text/Wiki/Parse/Default/Raw.php'],
                          cwd=ROOT, capture_output=True)
    before_tag_ok = proc.returncode == 0 and proc.stdout == before

    total_live = len(captures)
    print('REFCORR81 pins: 3 corrections + 1 measurement closure + 2 G2 nonregression controls + 8 scope controls + 4 mechanism variations')
    print('  source hash pins:              %d/%d failures=%s' % (len(cases) - len(source_fail), len(cases), source_fail))
    print('  expected-render byte pins:     %d/%d failures=%s' % (len(expected) - len(byte_fail), len(expected), byte_fail))
    print('  frozen capture validity/SHA:   %d/%d failures=%s' % (total_live - len(capture_fail), total_live, capture_fail))
    print('  exact live fragment bytes:     %d/%d failures=%s' % (total_live - len(exact_live_fail), total_live, exact_live_fail))
    print('  one-purify canonical fidelity: %d/%d failures=%s' % (total_live - len(canonical_fail), total_live, canonical_fail))
    print('  correction movement:           %d/%d failures=%s' % (len(CORRECTIONS) - len(correction_fail), len(CORRECTIONS), correction_fail))
    print('  measurement closure:           %s failures=%s' % ('pass' if not closure_fail else 'fail', closure_fail))
    print('  control byte identity:         %d/%d failures=%s' % (len(unchanged_ids) - len(control_identity_fail), len(unchanged_ids), control_identity_fail))
    print('  mechanism variation movement:  %d/%d failures=%s' % (len(VARIATIONS) - len(variation_movement_fail), len(VARIATIONS), variation_movement_fail))
    print('  before-render replay pins:     %d/%d failures=%s' % (len(before_rows) - len(before_replay_fail), len(before_rows), before_replay_fail))
    print('  after-render record pins:      %d/%d failures=%s' % (len(after_rows) - len(after_record_fail), len(after_rows), after_record_fail))
    print('  token mechanism pins:          %s failures=%s' % ('pass' if not mechanism_fail else 'fail', mechanism_fail))
    print('  before-copy chain:             sha256=%s snapshot-102=%s' % (before_sha_ok, before_tag_ok))
    if (source_fail or byte_fail or capture_fail or exact_live_fail or canonical_fail or correction_fail
            or closure_fail or control_identity_fail or variation_movement_fail or before_replay_fail
            or after_record_fail or mechanism_fail or not before_sha_ok or not before_tag_ok):
        sys.exit(1)


if __name__ == '__main__':
    main()
