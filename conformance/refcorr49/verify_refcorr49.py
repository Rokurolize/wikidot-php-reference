#!/usr/bin/env python3
import json
import subprocess
import sys
from pathlib import Path

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]
CENSUS = Path('/home/roku/.local/state/wikijump/muse-bhl/post-agy-finish/lanes/ref-census-cn')
sys.path.insert(0, str(CENSUS))
import census_compare_cn as cc


def main():
    cases = [json.loads(l) for l in (HERE / 'cases.jsonl').read_text(encoding='utf-8').splitlines() if l.strip()]
    expected = json.loads((HERE / 'expected.json').read_text(encoding='utf-8'))
    sys.path.insert(0, str((ROOT) / 'conformance'))
    from stage2_purify import purify_stage2_map, purify_stage2_str
    # REFCORR126 (#209): live Wikidot and current PHP-ref retain <p></p> for
    # `@@@@ @@@@`, whereas bare stage2_purify_map strips it via stock libtidy.so.58.
    SENTINEL = '\ue002'
    expected_shielded = {k: v.replace('<p></p>', f'<p>{SENTINEL}</p>') for k, v in expected.items()}
    expected = {k: v.replace(SENTINEL, '') for k, v in purify_stage2_map(ROOT, expected_shielded).items()}
    captures = json.loads((HERE / 'captures.json').read_text(encoding='utf-8'))
    payload = ''.join(json.dumps({'id': c['id'], 'source': c['source']}, ensure_ascii=False) + '\n' for c in cases)
    proc = subprocess.run(['php', str(ROOT / 'harness' / 'batch.php'), 'render'], input=payload, text=True, capture_output=True, cwd=ROOT, timeout=300)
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
        live_shielded = captures[cid]['html'].replace('<p></p>', f'<p>{SENTINEL}</p>')
        live_purified = purify_stage2_str(ROOT, live_shielded).replace(SENTINEL, '')
        if cc.canonical_census(got.get(cid, '')) != cc.canonical_census(live_purified):
            live_fail.append(cid)
    print('REFCORR49 pins: %d grouped pins checked' % len(expected))
    print('  expected-render byte pins: %d/%d  failures=%s' % (len(expected) - len(byte_fail), len(expected), byte_fail))
    print('  live canonical fidelity:   %d/%d  failures=%s' % (len(expected) - len(live_fail), len(expected), live_fail))
    if byte_fail or live_fail:
        sys.exit(1)


if __name__ == '__main__':
    main()
