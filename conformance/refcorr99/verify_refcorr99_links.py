#!/usr/bin/env python3
"""Verify REFCORR99 live-parity pins (#2633 Url.php + #2634 Freelink.php)."""
import hashlib
import json
import re
import subprocess
import sys
from pathlib import Path

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]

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


def main():
    cases = load_jsonl(HERE / 'cases.jsonl')
    byid = {c['id']: c for c in cases}
    corrections = [c['id'] for c in cases if c['role'] == 'correction']
    variations = [c['id'] for c in cases if c['role'] == 'variation']
    controls = [c['id'] for c in cases if c['role'] == 'control']
    expected = json.loads((HERE / 'expected.json').read_text(encoding='utf-8'))
    captures = json.loads((HERE / 'captures.json').read_text(encoding='utf-8'))
    after_rows = {row['id']: row['output'] for row in load_jsonl(HERE / 'after-render.jsonl')}
    sys.path.insert(0, str(ROOT / 'conformance'))
    from stage2_purify import purify_stage2_map
    expected = purify_stage2_map(ROOT, expected)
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

    after_record_fail = [cid for cid, want in after_rows.items() if got.get(cid) != want]

    print(f'REFCORR99 pins: {len(corrections)} live-backed corrections + {len(variations)} variation + {len(controls)} nonregression controls')
    print(f'  source hash pins:             {len(cases) - len(source_fail)}/{len(cases)} failures={source_fail}')
    print(f'  expected-render byte pins:    {len(expected) - len(byte_fail)}/{len(expected)} failures={byte_fail}')
    print(f'  frozen evidence validity/SHA: {"pass" if not capture_fail else "fail"} failures={capture_fail}')
    print(f'  mechanism pins:               {"pass" if not mechanism_fail else "fail"} failures={mechanism_fail}')
    print(f'  after-render record pins:     {len(after_rows) - len(after_record_fail)}/{len(after_rows)} failures={after_record_fail}')
    if (source_fail or byte_fail or capture_fail or mechanism_fail or after_record_fail):
        sys.exit(1)


if __name__ == '__main__':
    main()
