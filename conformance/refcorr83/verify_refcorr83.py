#!/usr/bin/env python3
"""Verify the REFCORR83 finding-1008 collapsible correction pins."""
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

PRIMARY = '1008-heading-collapsible-list-follower'
ORDERED = 'variation-ordered-list-follower'
CORRECTIONS = [PRIMARY, ORDERED]
CONTROLS = [
    'control-plain-follower',
    'control-multiline-heading',
    'control-no-heading-list-follower',
]
BEFORE_SHA256 = '9586313a9092251ebd06e297e754ab9137c44ff4002d42324d4d05321654ce6c'
AFTER_SHA256 = 'c942f5ad7d98243bd55754554f112db61e87c4fd7ddd112f2a36dee55f344f91'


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
    tmp = tempfile.TemporaryDirectory(prefix='refcorr83-base-')
    base = Path(tmp.name)
    for name in ('text-wiki', 'harness', 'wikidot-root'):
        shutil.copytree(ROOT / name, base / name)
    shutil.copyfile(HERE / 'Collapsible.php.before-refcorr83',
                    base / 'text-wiki' / 'Text' / 'Wiki' / 'Parse' / 'Default' / 'Collapsible.php')
    return tmp, base


def canonical_reference(html):
    rc, tidy = cc.rc.run_tidy(html)
    cc.rc.cleanup_tidy_tmp()
    if rc != 0:
        raise RuntimeError('reference purify pass failed')
    return cc.canonical_census(tidy)


def token_rows(raw):
    return list(json.loads(raw).values())


def collapsible_content(render):
    start = render.find('<div class="collapsible-block-content">')
    if start < 0:
        return None
    start += len('<div class="collapsible-block-content">\n')
    end = render.find('\n</div>', start)
    return None if end < 0 else render[start:end]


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

    got_raw = run_batch(ROOT, 'render', cases)
    got = {cid: value.rstrip('\n') for cid, value in got_raw.items()}
    tokens = run_batch(ROOT, 'tokens', cases)

    source_fail = [c['id'] for c in cases
                   if hashlib.sha256(c['source'].encode()).hexdigest() != c['source_sha256']]
    byte_fail = [cid for cid, want in expected.items() if got.get(cid) != want]

    cap = captures[PRIMARY]
    capture_fail = []
    if cap['source'] != byid[PRIMARY]['source']:
        capture_fail.append('source')
    if hashlib.sha256(cap['source'].encode()).hexdigest() != cap['source_sha256']:
        capture_fail.append('source-sha')
    if hashlib.sha256(cap['frozen_live_fragment'].encode()).hexdigest() != cap['frozen_live_fragment_sha256']:
        capture_fail.append('fragment-self-sha')
    for key, pathkey in (
        ('full_html_sha256', 'html_path'),
        ('page_source_sha256', 'page_source_path'),
        ('evidence_record_sha256', 'evidence_record_path'),
        ('captures_sha256', 'captures_path'),
    ):
        path = Path(cap[pathkey])
        if not path.is_file() or hashlib.sha256(path.read_bytes()).hexdigest() != cap[key]:
            capture_fail.append(key)
    html_path = Path(cap['html_path'])
    sidecar = html_path.with_name(html_path.name + '.sha256')
    if not sidecar.is_file() or cap['full_html_sha256'] not in sidecar.read_text(encoding='utf-8'):
        capture_fail.append('html-sha256-sidecar')
    if cap['valid'] is not True or cap['saved_source_matches'] is not True:
        capture_fail.append('validity-flags')
    if 'raw served HTML' not in cap['evidence_type'] or 'exact fragment bytes observable' not in cap['evidence_type']:
        capture_fail.append('evidence-type')
    if 'unobserved' not in cap['prior_refcorr76_caveat'] or 'not pinned' not in cap['prior_refcorr76_caveat']:
        capture_fail.append('prior-caveat-quote')
    if not cap['caveat_disposition'].startswith('retired by this raw served HTML capture'):
        capture_fail.append('caveat-not-retired')
    if cap['zero_live_access_in_this_round'] is not True:
        capture_fail.append('zero-live-access')

    live_exact_fail = []
    primary = got.get(PRIMARY, '')
    if primary != cap['frozen_live_fragment']:
        live_exact_fail.append('target-output-not-exact-live-fragment')
    if '<li>i</li>' not in primary or '<li><span>i</span></li>' in primary:
        live_exact_fail.append('bare-li-not-exact')
    if '<p><span>x</span></p>' not in primary:
        live_exact_fail.append('outside-x-paragraph-missing')
    content = collapsible_content(primary)
    if content != '<h1 id="toc0"></h1>':
        live_exact_fail.append('collapsible-content-not-empty-heading')
    if '<h1 id="toc0">x</h1>' in primary:
        live_exact_fail.append('x-remains-inside-heading-content')

    canonical_fail = []
    live_canonical = cc.canonical_census(cap['frozen_live_fragment'])
    ref_canonical = canonical_reference(primary)
    if live_canonical != ref_canonical:
        canonical_fail.append(PRIMARY)

    tmp, base = baseline_tree()
    try:
        baseline_raw = run_batch(base, 'render', cases)
    finally:
        tmp.cleanup()
    baseline = {cid: value.rstrip('\n') for cid, value in baseline_raw.items()}

    correction_fail = [cid for cid in CORRECTIONS if baseline.get(cid) == got.get(cid)]
    control_identity_fail = [cid for cid in CONTROLS if baseline.get(cid) != got.get(cid)]
    before_replay_fail = [cid for cid, want in before_rows.items() if baseline.get(cid) != want]
    after_record_fail = [cid for cid, want in after_rows.items() if got.get(cid) != want]

    mechanism_fail = []
    primary_tokens = token_rows(tokens[PRIMARY])
    primary_heading_ends = [tok[1] for tok in primary_tokens
                            if tok[0] == 'Heading' and tok[1].get('type') == 'end']
    if len(primary_heading_ends) != 1 or primary_heading_ends[0].get('collapsible_crossing'):
        mechanism_fail.append('target-heading-end-crossing-survives')
    if sum(1 for tok in primary_tokens if tok[0] == 'Paragraph' and tok[1].get('type') == 'start') != 1:
        mechanism_fail.append('target-body-paragraph-token-missing')
    ordered_tokens = token_rows(tokens[ORDERED])
    if any(tok[0] == 'Heading' and tok[1].get('type') == 'end' and tok[1].get('collapsible_crossing')
           for tok in ordered_tokens):
        mechanism_fail.append('ordered-heading-end-crossing-survives')
    multi_tokens = token_rows(tokens['control-multiline-heading'])
    multi_heading_ends = [tok[1] for tok in multi_tokens
                          if tok[0] == 'Heading' and tok[1].get('type') == 'end']
    if len(multi_heading_ends) != 1 or not multi_heading_ends[0].get('collapsible_crossing'):
        mechanism_fail.append('established-multiline-crossing-lost')

    before = (HERE / 'Collapsible.php.before-refcorr83').read_bytes()
    # REFCORR85 addendum: Collapsible.php was subsequently updated by REFCORR85
    # (1896-collapsible-heading-head-tail), so verify AFTER_SHA256 against the
    # snapshot-107 git object rather than the working tree.
    proc_s107 = subprocess.run(['git', 'show', 'snapshot-107:text-wiki/Text/Wiki/Parse/Default/Collapsible.php'],
                               cwd=ROOT, capture_output=True)
    current = proc_s107.stdout
    before_sha_ok = hashlib.sha256(before).hexdigest() == BEFORE_SHA256
    current_sha_ok = proc_s107.returncode == 0 and hashlib.sha256(current).hexdigest() == AFTER_SHA256
    proc = subprocess.run(['git', 'show', 'snapshot-104:text-wiki/Text/Wiki/Parse/Default/Collapsible.php'],
                          cwd=ROOT, capture_output=True)
    before_tag_ok = proc.returncode == 0 and proc.stdout == before
    proc_prev = subprocess.run(['git', 'show', 'd8a84ad^:text-wiki/Text/Wiki/Parse/Default/Collapsible.php'],
                               cwd=ROOT, capture_output=True)
    prev_tag_ok = proc_prev.returncode == 0 and proc_prev.stdout == current

    print('REFCORR83 pins: 1 live-backed finding-1008 correction + 1 ordered variation + 3 nonregression controls')
    print('  source hash pins:              %d/%d failures=%s' % (len(cases) - len(source_fail), len(cases), source_fail))
    print('  expected-render byte pins:     %d/%d failures=%s' % (len(expected) - len(byte_fail), len(expected), byte_fail))
    print('  frozen capture validity/SHA:   %s failures=%s' % ('pass' if not capture_fail else 'fail', capture_fail))
    print('  exact live fragment bytes:     %s failures=%s' % ('pass' if not live_exact_fail else 'fail', live_exact_fail))
    print('  one-purify canonical fidelity: %d/%d failures=%s' % (1 - len(canonical_fail), 1, canonical_fail))
    print('  correction movement:           %d/%d failures=%s' % (len(CORRECTIONS) - len(correction_fail), len(CORRECTIONS), correction_fail))
    print('  control byte identity:         %d/%d failures=%s' % (len(CONTROLS) - len(control_identity_fail), len(CONTROLS), control_identity_fail))
    print('  before-render replay pins:     %d/%d failures=%s' % (len(before_rows) - len(before_replay_fail), len(before_rows), before_replay_fail))
    print('  after-render record pins:      %d/%d failures=%s' % (len(after_rows) - len(after_record_fail), len(after_rows), after_record_fail))
    print('  token mechanism pins:          %s failures=%s' % ('pass' if not mechanism_fail else 'fail', mechanism_fail))
    print('  file chain:                    before_sha=%s snapshot-104=%s current_sha=%s pre-refcorr76=%s' % (before_sha_ok, before_tag_ok, current_sha_ok, prev_tag_ok))
    print('  retired caveat:                li span and body placement are exact pinned bytes; no normalizer remains')
    if (source_fail or byte_fail or capture_fail or live_exact_fail or canonical_fail
            or correction_fail or control_identity_fail or before_replay_fail or after_record_fail
            or mechanism_fail or not before_sha_ok or not current_sha_ok or not before_tag_ok or not prev_tag_ok):
        sys.exit(1)


if __name__ == '__main__':
    main()
