#!/usr/bin/env python3
"""Verify REFCORR89 live-parity pins (#2213/I1-I4 Expr/Ifexpr, #2280 Iftags, #2297 Tableadv)."""
import hashlib
import json
import re
import subprocess
import sys
import tempfile
from pathlib import Path

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]

RESTORE_MAP = {
    'Expr.parse.php.before-refcorr89': (
        'text-wiki/Text/Wiki/Parse/Default/Expr.php',
        'a3624a12c9432505fc5b09f880d6baa3094d126fb530824d4c587ff62a3a3d7c',
    ),
    'Ifexpr.parse.php.before-refcorr89': (
        'text-wiki/Text/Wiki/Parse/Default/Ifexpr.php',
        '812e988be18dfaafe257684c4625166661cd1d9766cb19143336deddf6cf39e9',
    ),
    'Iftags.parse.php.before-refcorr89': (
        'text-wiki/Text/Wiki/Parse/Default/Iftags.php',
        'c6b2b3351835ee5fc4cc8643f338d27b225e8ae1a5223ae730c7fb6e107b9049',
    ),
    'Tableadv.parse.php.before-refcorr89': (
        'text-wiki/Text/Wiki/Parse/Default/Tableadv.php',
        'b72a9a291ef7c5c16fa37ae38845e681b0c79792e6e34a701a69f63fbd5b7b85',
    ),
}


def load_jsonl(path):
    return [json.loads(line) for line in path.read_text(encoding='utf-8').splitlines() if line.strip()]


def norm_block(html):
    html = re.sub(r'\s+id="toc\d+"', '', html)
    html = re.sub(r'>\s+<', '><', html.strip())
    return html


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
    tmp = tempfile.TemporaryDirectory(prefix='refcorr89-base-')
    base = Path(tmp.name)
    archive = subprocess.check_output(['git', 'archive', 'snapshot-111', 'text-wiki', 'harness', 'wikidot-root'], cwd=ROOT)
    subprocess.run(['tar', '-xf', '-'], cwd=base, input=archive, check=True)
    return tmp, base


def main():
    cases = load_jsonl(HERE / 'cases.jsonl')
    byid = {c['id']: c for c in cases}
    corrections = [c['id'] for c in cases if c['role'] == 'correction']
    variations = [c['id'] for c in cases if c['role'] == 'variation']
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
    tokens = run_batch(ROOT, 'tokens', cases)

    source_fail = [c['id'] for c in cases
                   if hashlib.sha256(c['source'].encode('utf-8')).hexdigest() != c['source_sha256']]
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
        if cap.get('match_mode') == 'norm_block':
            if norm_block(got.get(cid, '')) != norm_block(cap['live_html']):
                capture_fail.append(cid + ':live-html-norm-mismatch')
        else:
            if got.get(cid) != cap['live_html']:
                capture_fail.append(cid + ':live-html-mismatch')

    tmp, base = baseline_tree()
    try:
        baseline_raw = run_batch(base, 'render', cases)
    finally:
        tmp.cleanup()
    baseline = purify_stage2_map(ROOT, {cid: value.rstrip('\n') for cid, value in baseline_raw.items()})

    correction_fail = [cid for cid in corrections if baseline.get(cid) == got.get(cid)]
    variation_fail = [cid for cid in variations if baseline.get(cid) == got.get(cid)]
    control_identity_fail = [cid for cid in controls if baseline.get(cid) != got.get(cid)]
    before_replay_fail = [cid for cid, want in before_rows.items() if baseline.get(cid) != want]
    after_record_fail = [cid for cid, want in after_rows.items() if got.get(cid) != want]

    mechanism_fail = []
    # 2297: Tableadv hcell token attrs must exclude scope and headers while preserving colspan/rowspan/id/class
    hcell_toks = [v[1] for v in json.loads(tokens['h9-tbl-adv-hcell-attrs']).values()
                  if isinstance(v, list) and v[0] == 'Tableadv' and v[1].get('type') == 'cellStart']
    if not hcell_toks:
        mechanism_fail.append('h9-hcell-token-missing')
    else:
        attrs = hcell_toks[0].get('attrs', {})
        if 'scope' in attrs or 'headers' in attrs or 'abbr' in attrs:
            mechanism_fail.append(f'h9-hcell-forbidden-attrs={attrs}')
        if attrs.get('colspan') != '2' or attrs.get('rowspan') != '1' or attrs.get('id') != 'u-hid':
            mechanism_fail.append(f'h9-hcell-missing-attrs={attrs}')
    # 2280: [[#if 0 | a | b | c]] renders <p>b</p>
    if got.get('h10-pre-if-false-3pipes') != '<p>b</p>':
        mechanism_fail.append(f'h10-hashif={got.get("h10-pre-if-false-3pipes")!r}')
    # I3: ABS(-5) rejected as undefined function (case-sensitive live behavior)
    if got.get('i3-fn-abs-upper') != '<p>run-time error: undefined function &quot;ABS&quot;</p>':
        mechanism_fail.append(f'i3-abs-upper={got.get("i3-fn-abs-upper")!r}')
    # I4: single-pass ordering for #if inside #ifexpr and #ifexpr inside #if
    if got.get('i4-nest-if-in-ifexpr') != '<p>[<a href="#if">1 | c</a>]</p>':
        mechanism_fail.append(f'i4-nest-if-in-ifexpr={got.get("i4-nest-if-in-ifexpr")!r}')
    if got.get('i4-nest-ifexpr-in-if') != '<p>[<a href="#ifexpr">1 | c</a>]</p>':
        mechanism_fail.append(f'i4-nest-ifexpr-in-if={got.get("i4-nest-ifexpr-in-if")!r}')

    chain_fail = []
    for snap, (rel, want_sha) in RESTORE_MAP.items():
        snap_bytes = (HERE / snap).read_bytes()
        if hashlib.sha256(snap_bytes).hexdigest() != want_sha:
            chain_fail.append(snap + ':sha256')
        proc = subprocess.run(['git', 'show', f'snapshot-111:{rel}'], cwd=ROOT, capture_output=True)
        if proc.returncode != 0 or proc.stdout != snap_bytes:
            chain_fail.append(snap + ':snapshot-111')

    print(f'REFCORR89 pins: {len(corrections)} live-backed corrections + {len(variations)} mechanism variations + {len(controls)} nonregression controls')
    print(f'  source hash pins:             {len(cases) - len(source_fail)}/{len(cases)} failures={source_fail}')
    print(f'  expected-render byte pins:    {len(expected) - len(byte_fail)}/{len(expected)} failures={byte_fail}')
    print(f'  frozen evidence validity/SHA: {"pass" if not capture_fail else "fail"} failures={capture_fail}')
    print(f'  correction movement:          {len(corrections) - len(correction_fail)}/{len(corrections)} failures={correction_fail}')
    print(f'  variation movement:           {len(variations) - len(variation_fail)}/{len(variations)} failures={variation_fail}')
    print(f'  control byte identity:        {len(controls) - len(control_identity_fail)}/{len(controls)} failures={control_identity_fail}')
    print(f'  before-render replay pins:    {len(before_rows) - len(before_replay_fail)}/{len(before_rows)} failures={before_replay_fail}')
    print(f'  after-render record pins:     {len(after_rows) - len(after_record_fail)}/{len(after_rows)} failures={after_record_fail}')
    print(f'  token mechanism pins:         {"pass" if not mechanism_fail else "fail"} failures={mechanism_fail}')
    print(f'  before-copy snapshot-111:     {len(RESTORE_MAP) - len(chain_fail)}/{len(RESTORE_MAP)} failures={chain_fail}')

    if (source_fail or byte_fail or capture_fail or correction_fail or variation_fail
            or control_identity_fail or before_replay_fail or after_record_fail
            or mechanism_fail or chain_fail):
        sys.exit(1)


if __name__ == '__main__':
    main()
