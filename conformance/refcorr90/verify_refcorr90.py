#!/usr/bin/env python3
"""Verify REFCORR90 live-parity pins across 10 issues (#2269, #2272, #2274, #2282, #2294, #2296, #2298, #2299, #2300, #2301)."""
import hashlib
import json
import subprocess
import sys
from pathlib import Path

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]
# REFCORR410 removed the replay of the parser from before this round: it renders old source files that git keeps, and compares them with the present parser.

def load_jsonl(path):
    return [json.loads(line) for line in path.read_text(encoding='utf-8').splitlines() if line.strip()]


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
    from stage2_purify import purify_stage2_map, purify_stage2_str
    expected = purify_stage2_map(ROOT, expected)
    after_rows = purify_stage2_map(ROOT, after_rows)

    got_raw = run_batch(ROOT, 'render', cases)
    got = {cid: value.rstrip('\n') for cid, value in got_raw.items()}
    tokens = run_batch(ROOT, 'tokens', cases)

    source_fail = [c['id'] for c in cases
                   if hashlib.sha256(c['source'].encode('utf-8')).hexdigest() != c['source_sha256']]
    # REFCORR126 (#200) supersedes REFCORR122: live saved pages emit
    # class="newpage" on nonexistent uppercase/mixed-case opaque-scheme local
    # links, matching this round's original expected.json and after-render.jsonl.
    byte_fail = [cid for cid, want in expected.items() if got.get(cid) != want]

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
        mode = cap.get('match_mode', 'exact')
        actual = got.get(cid, '')
        want_live = cap['live_html']
        if mode == 'strip_newpage':
            if actual.replace(' class="newpage"', '') != want_live:
                capture_fail.append(cid + ':live-html-mismatch')
        elif mode == 'strip_lead_nl':
            if actual.lstrip('\n') != want_live:
                capture_fail.append(cid + ':live-html-mismatch')
        else:
            if actual != purify_stage2_str(ROOT, want_live):
                capture_fail.append(cid + ':live-html-mismatch')

    after_record_fail = [cid for cid, want in after_rows.items() if got.get(cid) != want]

    mechanism_fail = []
    # #2269: uppercase MAILTO: slugifies to local page token (no external url)
    fl_toks = [v[1] for v in json.loads(tokens['2269-mailto-upper']).values()
               if isinstance(v, list) and v[0] == 'Freelink']
    if not fl_toks or fl_toks[0].get('url') is not None or fl_toks[0].get('page') != 'mailto:a-b-com':
        mechanism_fail.append(f'2269-freelink-tok={fl_toks}')
    # #2294: Anchor start token carries edge_lead and Strong wraps it
    a_toks = [v for v in json.loads(tokens['2294-bold-anchor']).values()
              if isinstance(v, list) and v[0] in ('Anchor', 'Strong')]
    if not any(v[0] == 'Strong' and v[1].get('type') == 'start' for v in a_toks):
        mechanism_fail.append(f'2294-strong-missing={a_toks}')
    # #2299: nested [[span_]] emits two Span start tokens
    sp_starts = [v for v in json.loads(tokens['2299-span-scored-nested']).values()
                 if isinstance(v, list) and v[0] == 'Span' and v[1].get('type') == 'start']
    if len(sp_starts) != 2:
        mechanism_fail.append(f'2299-span-starts={len(sp_starts)}')

    print(f'REFCORR90 pins: {len(corrections)} live-backed corrections + {len(variations)} mechanism variations + {len(controls)} nonregression controls')
    print(f'  source hash pins:             {len(cases) - len(source_fail)}/{len(cases)} failures={source_fail}')
    print(f'  expected-render byte pins:    {len(expected) - len(byte_fail)}/{len(expected)} failures={byte_fail}')
    print(f'  frozen evidence validity/SHA: {"pass" if not capture_fail else "fail"} failures={capture_fail}')
    print(f'  after-render record pins:     {len(after_rows) - len(after_record_fail)}/{len(after_rows)} failures={after_record_fail}')
    print(f'  token mechanism pins:         {"pass" if not mechanism_fail else "fail"} failures={mechanism_fail}')

    if source_fail or byte_fail or capture_fail or after_record_fail or mechanism_fail:
        sys.exit(1)


if __name__ == '__main__':
    main()
