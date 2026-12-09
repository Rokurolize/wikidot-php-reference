#!/usr/bin/env python3
"""Verify the REFCORR73 pins: 1164/1166/1167 measurement closures.

No PHP source is changed. All three findings are pinned as agreements between
live Wikidot and the snapshot-93 reference. Finding 1164's settled capture is
element-inspection only (no raw HTML), so its byte-level evidence is the exact
reference render plus an indexed live-structure oracle, with the stale
snapshot-59 reading pinned as negative provenance. Findings 1166/1167 and their
controls have raw-HTML captures and are compared under the binding symmetric
metric: live bytes canonicalized directly, reference output canonicalized
after exactly one purifyHtml/libtidy-equivalent pass, never tidied twice.
"""
import hashlib
import json
import subprocess
import sys
from pathlib import Path

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]
CENSUS = Path('/home/roku/.local/state/wikijump/muse-bhl/post-agy-finish/lanes/ref-census-cn')
sys.path.insert(0, str(CENSUS))
import census_compare_cn as cc

CLOSED_1164 = '1164-swallowed-term-line-paragraph-split'


def run_batch(mode, cases):
    payload = ''.join(json.dumps({'id': c['id'], 'source': c['source']}, ensure_ascii=False) + '\n'
                      for c in cases)
    proc = subprocess.run(['php', str(ROOT / 'harness' / 'batch.php'), mode],
                          input=payload, text=True, capture_output=True, cwd=ROOT, timeout=300)
    if proc.returncode:
        sys.stderr.write(proc.stderr)
        sys.exit(proc.returncode)
    got = {}
    for line in proc.stdout.splitlines():
        if line.strip():
            row = json.loads(line)
            got[row['id']] = row.get('output', row.get('error', ''))
    return got


def main():
    cases = [json.loads(l) for l in (HERE / 'cases.jsonl').read_text(encoding='utf-8').splitlines() if l.strip()]
    expected = json.loads((HERE / 'expected.json').read_text(encoding='utf-8'))
    sys.path.insert(0, str((ROOT) / 'conformance'))
    from stage2_purify import purify_stage2_map
    expected = purify_stage2_map(ROOT, expected)
    captures = json.loads((HERE / 'captures.json').read_text(encoding='utf-8'))

    got = run_batch('render', cases)
    byte_fail = [cid for cid, want in expected.items() if got.get(cid, '').rstrip('\n') != want]

    validity_fail = []
    for cid, cap in captures.items():
        if hashlib.sha256(cap['source'].encode()).hexdigest() != cap['source_sha256']:
            validity_fail.append(cid + ':source-sha')
        if not (cap['valid'] and cap['stable'] and cap['saved_source_matches']):
            validity_fail.append(cid + ':validity')

    # 1164 structure-only closure.
    structure_fail = []
    c1164 = captures[CLOSED_1164]
    if c1164['reference_snapshot93_redived'] != expected[CLOSED_1164]:
        structure_fail.append('1164:snapshot93-rederive')
    if c1164['reference_snapshot59'] == c1164['reference_snapshot93_redived']:
        structure_fail.append('1164:stale-snapshot-not-distinguished')
    for needle in ('text a at top level', '<br>', '<p>b</p>', "': ' line invisible", 'no dl/dt/dd'):
        if needle not in c1164['live_structure']:
            structure_fail.append('1164:' + needle)

    # 1166/1167 and controls: one-purify symmetric canonical comparison.
    canonical_fail, tidy_fail = [], []
    for cid, cap in captures.items():
        if cid == CLOSED_1164:
            continue
        if hashlib.sha256(cap['html'].encode()).hexdigest() != cap['html_sha256']:
            validity_fail.append(cid + ':html-sha')
        rc, tidy = cc.rc.run_tidy(got.get(cid, '').rstrip('\n'))
        cc.rc.cleanup_tidy_tmp()
        if rc != 0:
            tidy_fail.append(cid)
            continue
        if cc.canonical_census(cap['html']) != cc.canonical_census(tidy):
            canonical_fail.append(cid)

    print('REFCORR73 findings: 3 measurement closures (1164, 1166, 1167) + controls')
    print('  exact snapshot-93 render pins: %d/%d failures=%s' % (len(expected) - len(byte_fail), len(expected), byte_fail))
    print('  capture validity/source SHA:   %d/%d failures=%s' % (len(captures) - len(validity_fail), len(captures), validity_fail))
    print('  1164 live-structure oracle:    %s failures=%s' % ('pass' if not structure_fail else 'fail', structure_fail))
    print('  one-purify live fidelity:      %d/%d failures=%s tidy=%s'
          % (len(captures) - 1 - len(canonical_fail), len(captures) - 1, canonical_fail, tidy_fail))
    print('  stale snapshot-59 reading:     %s' % c1164['reference_snapshot59'])
    if byte_fail or validity_fail or structure_fail or canonical_fail or tidy_fail:
        sys.exit(1)


if __name__ == '__main__':
    main()
