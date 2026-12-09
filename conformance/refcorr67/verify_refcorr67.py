#!/usr/bin/env python3
"""Verify the REFCORR67 leading-horizontal-rule pins against the current checkout."""
import json
import re
import subprocess
import sys
from pathlib import Path

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]
CASES = HERE / 'cases.jsonl'
EXPECTED = HERE / 'expected.json'
CAPTURES = HERE / 'captures.json'
CENSUS = Path('/home/roku/.local/state/wikijump/muse-bhl/post-agy-finish/lanes/ref-census-cn')
sys.path.insert(0, str(CENSUS))
import census_compare_cn as cc


def canon_verifier(s):
    s = s.replace('&nbsp;', ' ')
    s = re.sub(r'\s+', ' ', s)
    s = re.sub(r'>\s+<', '><', s)
    return s.strip()


def canon_ref(raw):
    trc, tidy = cc.rc.run_tidy(raw)
    cc.rc.cleanup_tidy_tmp()
    return cc.canonical_census(tidy)


def main():
    cases = [json.loads(l) for l in CASES.read_text(encoding='utf-8').splitlines() if l.strip()]
    expected = json.loads(EXPECTED.read_text(encoding='utf-8'))
    sys.path.insert(0, str((ROOT) / 'conformance'))
    from stage2_purify import purify_stage2_map
    expected = purify_stage2_map(ROOT, expected)
    captures = json.loads(CAPTURES.read_text(encoding='utf-8'))
    payload = ''.join(json.dumps({k: c[k] for k in ('id', 'source')}, ensure_ascii=False) + '\n'
                      for c in cases)
    proc = subprocess.run(['php', str(ROOT / 'harness' / 'batch.php'), 'render'],
                          input=payload, text=True, capture_output=True, cwd=ROOT, timeout=300)
    if proc.returncode:
        sys.stderr.write(proc.stderr)
        sys.exit(proc.returncode)
    got = {}
    for line in proc.stdout.splitlines():
        if line.strip():
            row = json.loads(line)
            got[row['id']] = row.get('output', row.get('error', '')).rstrip('\n')

    byte_fail = []
    live_fail = []
    for cid, want in expected.items():
        if got.get(cid) != want:
            byte_fail.append(cid)
    for cid, cap in captures.items():
        ref_c = canon_verifier(canon_ref(got.get(cid, '')))
        live_c = canon_verifier(cc.canonical_census(cap['html']))
        if ref_c != live_c:
            live_fail.append(cid)
    print('REFCORR67 pins: %d grouped pins checked' % len(expected))
    print('  expected-render byte pins: %d/%d  failures=%s'
          % (len(expected) - len(byte_fail), len(expected), byte_fail))
    print('  live canonical fidelity:   %d/%d  failures=%s'
          % (len(captures) - len(live_fail), len(captures), live_fail))

    # Regression guard for the corpus-sized backtracking failure measured on
    # evviva-l-arte while correcting REFCORR67: a whole-document nested regex
    # can exceed PCRE limits and return null, wiping the render. The scanner
    # must keep very large empty-Raw runs renderable.
    stress_source = '@@@@\n' * 20000 + '----\n'
    stress = subprocess.run(
        ['php', str(ROOT / 'harness' / 'batch.php'), 'render'],
        input=json.dumps({'id': 'large-empty-raw-stress', 'source': stress_source},
                         ensure_ascii=False) + '\n',
        text=True, capture_output=True, cwd=ROOT, timeout=300)
    stress_ok = False
    if stress.returncode == 0 and stress.stdout.strip():
        stress_row = json.loads(stress.stdout)
        stress_out = stress_row.get('output', '')
        stress_ok = bool(stress_out) and '<hr />' in stress_out
    print('  large-empty-raw stress guard: %s' % ('pass' if stress_ok else 'FAIL'))
    if byte_fail or live_fail or not stress_ok:
        sys.exit(1)


if __name__ == '__main__':
    main()
