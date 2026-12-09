#!/usr/bin/env python3
"""Verify REFCORR80 automatic-link href backslash normalization."""
import hashlib
import json
import re
import shutil
import subprocess
import sys
import tempfile
from html.parser import HTMLParser
from pathlib import Path

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]
CENSUS = Path('/home/roku/.local/state/wikijump/muse-bhl/post-agy-finish/lanes/ref-census-cn')
sys.path.insert(0, str(CENSUS))
import census_compare_cn as cc

PRIMARY = ['t5-0581', 't5-0616', 't5-0619', 't5-0699', 't5-0702']
CONTROLS = [
    'control-bare-no-backslash',
    'control-bracketed-no-backslash',
    'control-bracketed-nbsp-no-backslash',
    'control-starred-no-backslash',
    'control-starred-nbsp-no-backslash',
]
BEFORE_SHA256 = '3f786ffab1f76ebc0e66de1062e02c6d1b528b5c0bf2a9bf2af42303be6be25f'


def run_batch(root, cases, mode='render'):
    payload = ''.join(json.dumps({'id': c['id'], 'source': c['source']}, ensure_ascii=False) + '\n'
                      for c in cases)
    proc = subprocess.run(['php', str(root / 'harness' / 'batch.php'), mode],
                          input=payload, text=True, capture_output=True, cwd=root, timeout=300)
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
    tmp = tempfile.TemporaryDirectory(prefix='refcorr80-base-')
    base = Path(tmp.name)
    for name in ('text-wiki', 'harness', 'wikidot-root'):
        shutil.copytree(ROOT / name, base / name)
    shutil.copyfile(HERE / 'Url.php.before-refcorr80',
                    base / 'text-wiki' / 'Text' / 'Wiki' / 'Render' / 'Xhtml' / 'Url.php')
    return tmp, base


class FirstAnchor(HTMLParser):
    def __init__(self):
        super().__init__(convert_charrefs=True)
        self.attrs = None
        self.inside = False
        self.text = []

    def handle_starttag(self, tag, attrs):
        if tag == 'a' and self.attrs is None:
            self.attrs = dict(attrs)
            self.inside = True

    def handle_endtag(self, tag):
        if tag == 'a' and self.inside:
            self.inside = False

    def handle_data(self, data):
        if self.inside:
            self.text.append(data)


def anchor_facts(html):
    parser = FirstAnchor()
    parser.feed(html)
    parser.close()
    attrs = parser.attrs or {}
    return attrs.get('href'), ''.join(parser.text), attrs.get('target')


def canonical_reference(html):
    rc, tidy = cc.rc.run_tidy(html)
    cc.rc.cleanup_tidy_tmp()
    if rc != 0:
        raise RuntimeError('reference purify pass failed')
    return cc.canonical_census(tidy)


def mask_unobserved_target(html):
    return re.sub(r'\s+target="[^"]*"', '', html)


def main():
    cases = [json.loads(line) for line in (HERE / 'cases.jsonl').read_text(encoding='utf-8').splitlines() if line.strip()]
    expected = json.loads((HERE / 'expected.json').read_text(encoding='utf-8'))
    captures = json.loads((HERE / 'captures.json').read_text(encoding='utf-8'))
    before_rows = {row['id']: row['output'] for row in
                   (json.loads(line) for line in (HERE / 'before-render.jsonl').read_text(encoding='utf-8').splitlines() if line.strip())}
    after_rows = {row['id']: row['output'] for row in
                  (json.loads(line) for line in (HERE / 'after-render.jsonl').read_text(encoding='utf-8').splitlines() if line.strip())}
    sys.path.insert(0, str(ROOT / 'conformance'))
    from stage2_purify import purify_stage2_map
    expected = purify_stage2_map(ROOT, expected)
    before_rows = purify_stage2_map(ROOT, before_rows)
    after_rows = purify_stage2_map(ROOT, after_rows)

    got = run_batch(ROOT, cases)
    got_rstripped = {cid: html.rstrip('\n') for cid, html in got.items()}

    source_fail = [c['id'] for c in cases
                   if hashlib.sha256(c['source'].encode()).hexdigest() != c['source_sha256']]
    byte_fail = [cid for cid, want in expected.items() if got_rstripped.get(cid) != want]

    capture_fail = []
    for cid in PRIMARY:
        cap = captures[cid]
        case = next(c for c in cases if c['id'] == cid)
        if cap['source'] != case['source']:
            capture_fail.append(cid + ':source')
        if hashlib.sha256(cap['source'].encode()).hexdigest() != cap['source_sha256']:
            capture_fail.append(cid + ':source-sha')
        if hashlib.sha256(cap['html'].encode()).hexdigest() != cap['html_sha256']:
            capture_fail.append(cid + ':html-sha')
        if not (cap['valid'] and cap['stable'] is None and cap['saved_source_matches']):
            capture_fail.append(cid + ':validity')
        if cap['target_attribute_observed'] is not False or cap['raw_entity_spelling_observed'] is not False:
            capture_fail.append(cid + ':caveat-flags')

    anchor_fail = []
    for cid in PRIMARY:
        cap = captures[cid]
        href, text, target = anchor_facts(got_rstripped.get(cid, ''))
        if href != cap['href'] or text != cap['link_text']:
            anchor_fail.append(cid)
        if cid in ('t5-0699', 't5-0702') and target != '_blank':
            anchor_fail.append(cid + ':reference-target-regression')
        if cid not in ('t5-0699', 't5-0702') and target is not None:
            anchor_fail.append(cid + ':unexpected-target')

    canonical_fail = []
    for cid in PRIMARY:
        cap = captures[cid]
        live_canonical = cc.canonical_census(cap['html'])
        ref_canonical = canonical_reference(got_rstripped[cid])
        if mask_unobserved_target(live_canonical) != mask_unobserved_target(ref_canonical):
            canonical_fail.append(cid)

    tmp, base = baseline_tree()
    try:
        baseline = run_batch(base, cases)
        baseline_stage1 = run_batch(base, cases, 'render-raw')
    finally:
        tmp.cleanup()
    control_identity_fail = [cid for cid in CONTROLS if baseline.get(cid) != got.get(cid)]
    before_replay_fail = [cid for cid in PRIMARY if baseline.get(cid, '').rstrip('\n') != before_rows.get(cid)]
    after_record_fail = [cid for cid in PRIMARY if got_rstripped.get(cid) != after_rows.get(cid)]
    movement_fail = []
    got_stage1 = run_batch(ROOT, cases, 'render-raw')
    for cid in PRIMARY:
        if baseline.get(cid) == got.get(cid) and baseline_stage1.get(cid) == got_stage1.get(cid):
            movement_fail.append(cid + ':not-corrected')
        if '\\c">' in got_rstripped.get(cid, ''):
            movement_fail.append(cid + ':visible-backslash-lost')

    before = (HERE / 'Url.php.before-refcorr80').read_bytes()
    before_sha_ok = hashlib.sha256(before).hexdigest() == BEFORE_SHA256
    proc = subprocess.run(['git', 'show', 'snapshot-95:text-wiki/Text/Wiki/Render/Xhtml/Url.php'],
                          cwd=ROOT, capture_output=True)
    before_tag_ok = proc.returncode == 0 and proc.stdout == before

    print('REFCORR80 pins: 5 live-backed automatic-link shapes + 5 no-backslash scope controls')
    print('  source hash pins:              %d/%d  failures=%s' % (len(cases) - len(source_fail), len(cases), source_fail))
    print('  expected-render byte pins:     %d/%d  failures=%s' % (len(expected) - len(byte_fail), len(expected), byte_fail))
    print('  frozen capture validity/SHA:   %d/%d  failures=%s' % (len(PRIMARY) - len(capture_fail), len(PRIMARY), capture_fail))
    print('  exact href/text oracles:       %d/%d  failures=%s' % (len(PRIMARY) - len(anchor_fail), len(PRIMARY), anchor_fail))
    print('  one-purify canonical fidelity: %d/%d  failures=%s' % (len(PRIMARY) - len(canonical_fail), len(PRIMARY), canonical_fail))
    print('  no-backslash byte identity:    %d/%d  failures=%s' % (len(CONTROLS) - len(control_identity_fail), len(CONTROLS), control_identity_fail))
    print('  before-render replay pins:     %d/%d  failures=%s' % (len(PRIMARY) - len(before_replay_fail), len(PRIMARY), before_replay_fail))
    print('  after-render record pins:      %d/%d  failures=%s' % (len(PRIMARY) - len(after_record_fail), len(PRIMARY), after_record_fail))
    print('  correction movement/scope:     %s  failures=%s' % ('pass' if not movement_fail else 'fail', movement_fail))
    print('  before-copy chain:             sha256=%s snapshot-95=%s' % (before_sha_ok, before_tag_ok))
    print('  evidence caveat:               target attributes and raw entity spelling unobserved; canonical live comparison masks only target')
    if (source_fail or byte_fail or capture_fail or anchor_fail or canonical_fail or control_identity_fail
            or before_replay_fail or after_record_fail or movement_fail or not before_sha_ok or not before_tag_ok):
        sys.exit(1)


if __name__ == '__main__':
    main()
