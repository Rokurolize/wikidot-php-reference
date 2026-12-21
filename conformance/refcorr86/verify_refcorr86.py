#!/usr/bin/env python3
"""Verify REFCORR86 explicit-list loose-text preservation pins."""
import hashlib
import json
import shutil
import subprocess
import sys
import tempfile
from pathlib import Path

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]

CORRECTIONS = ['ul-loose-before-li', 'ul-loose-between-li', 'ol-loose-before-li']
VARIATIONS = [
    'variation-ol-loose-between-li',
    'variation-scored-ul-loose-before-li',
]
CONTROLS = [
    'control-no-loose-items',
    'control-whitespace-between-items',
    'control-loose-after-last-item',
    'control-text-only-no-li',
    'control-nested-lists',
]
BEFORE_FILE = 'List.php.before-refcorr86'
BEFORE_REL = 'text-wiki/Text/Wiki/Parse/Default/List.php'
BEFORE_SHA256 = '93e5782ca02a9b462febe317fa8db3df68d93978d95b13242d203ea9e3373be5'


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


def baseline_tree():
    tmp = tempfile.TemporaryDirectory(prefix='refcorr86-base-')
    base = Path(tmp.name)
    archive = subprocess.check_output(
        ['git', 'archive', '--format=tar', 'snapshot-108', 'text-wiki', 'wikidot-root', 'harness'],
        cwd=ROOT,
    )
    subprocess.run(['tar', '-xf', '-'], cwd=base, input=archive, check=True)
    if (HERE / BEFORE_FILE).read_bytes() != (base / BEFORE_REL).read_bytes():
        raise ValueError(f'{BEFORE_FILE} differs from snapshot-108 in {BEFORE_REL}')
    return tmp, base


def list_tokens(raw):
    tokens = json.loads(raw)
    return [opt.get('type') for _, (rule, opt) in tokens.items() if rule == 'List']


def main():
    cases = load_jsonl(HERE / 'cases.jsonl')
    byid = {c['id']: c for c in cases}
    expected = json.loads((HERE / 'expected.json').read_text(encoding='utf-8'))
    captures = json.loads((HERE / 'captures.json').read_text(encoding='utf-8'))
    before_rows = {row['id']: row['output'] for row in load_jsonl(HERE / 'before-render.jsonl')}
    after_rows = {row['id']: row['output'] for row in load_jsonl(HERE / 'after-render.jsonl')}
    sys.path.insert(0, str(ROOT / 'conformance'))
    from stage2_purify import purify_stage2_map, purify_stage2_str
    expected = purify_stage2_map(ROOT, expected)
    before_rows = purify_stage2_map(ROOT, before_rows)
    after_rows = purify_stage2_map(ROOT, after_rows)

    got_raw = run_batch(ROOT, 'render', cases)
    got = {cid: value.rstrip('\n') for cid, value in got_raw.items()}
    tokens = run_batch(ROOT, 'tokens', cases)

    source_fail = [c['id'] for c in cases
                   if hashlib.sha256(c['source'].encode('utf-8')).hexdigest() != c['source_sha256']]
    # REFCORR87 addendum: control-text-only-no-li ([[ul]]\nfirst\n\nsecond\n[[/ul]])
    # was a nonregression control in REFCORR86, subsequently superseded by
    # root saved-page live evidence in Rokurolize/ftml#2184 (final blank-line
    # run in a no-[[li]] explicit list stays bare at page root rather than
    # wrapping in <p>). Keep expected.json and before/after-render.jsonl
    # untouched as historical snapshot-109 provenance.
    # Port of 54fa9c031c94 (#2184) restores the list terminator newline on top
    # of REFCORR87's Paragraph correction, so the superseded control has two
    # pinned states: current output (`</ul>\n<br />`) and the REFCORR87-era
    # hybrid output (`</ul><br />`) produced by this verifier's baseline tree.
    SUPERSEDED_REFCORR87 = {
        'control-text-only-no-li': '<ul>\n<li style="list-style: none">firstsecond</li>\n</ul>\n<br />',
    }
    # REFCORR100 addendum: control-loose-after-last-item ([[ul]]\n[[li]]a[[/li]]\ntail\n[[/ul]])
    # was an unverified nonregression control in REFCORR86 ("tail-after-last-item
    # handling deliberately unchanged (no live evidence)"), subsequently superseded
    # by saved-page live evidence in Rokurolize/ftml#2624
    # (sandbox-for-codex.wikidot.com/ab1-explist-tail-20261208-215653-24f85b69,
    # rev 0 / revision_id 1548886617): live Wikidot appends trailing loose text
    # after the final [[/li]] onto the last <li> item. Keep expected.json and
    # before/after-render.jsonl untouched as historical snapshot-109 provenance.
    SUPERSEDED_REFCORR100 = {
        'control-loose-after-last-item': '<ul>\n<li>atail</li>\n</ul><br />',
    }
    SUPERSEDED_CURRENT = purify_stage2_map(ROOT, {**SUPERSEDED_REFCORR87, **SUPERSEDED_REFCORR100})
    byte_fail = [cid for cid, want in expected.items()
                 if got.get(cid) != SUPERSEDED_CURRENT.get(cid, want)]

    prov = captures['provenance']
    capture_fail = []
    for pathkey, hashkey in (('evidence_cases_path', 'evidence_cases_sha256'),
                             ('evidence_results_path', 'evidence_results_sha256')):
        path = Path(prov[pathkey])
        if not path.is_file() or hashlib.sha256(path.read_bytes()).hexdigest() != prov[hashkey]:
            capture_fail.append(hashkey)

    live_exact_fail = []
    for cid in CORRECTIONS:
        cap = captures['cases'][cid]
        if cap['source'] != byid[cid]['source']:
            live_exact_fail.append(cid + ':source')
        if hashlib.sha256(cap['source'].encode('utf-8')).hexdigest() != cap['source_sha256']:
            live_exact_fail.append(cid + ':source-sha')
        if hashlib.sha256(cap['live_html'].encode('utf-8')).hexdigest() != cap['live_html_sha256']:
            live_exact_fail.append(cid + ':live-html-sha')
        if got.get(cid) != purify_stage2_str(ROOT, cap['live_html'] + cap['root_terminator']):
            live_exact_fail.append(cid + ':live-fragment-not-exact-prefix')

    tmp, base = baseline_tree()
    try:
        baseline_raw = run_batch(base, 'render', cases)
    finally:
        tmp.cleanup()
    baseline = purify_stage2_map(ROOT, {cid: value.rstrip('\n') for cid, value in baseline_raw.items()})

    correction_fail = [cid for cid in CORRECTIONS if baseline.get(cid) == got.get(cid)]
    variation_fail = [cid for cid in VARIATIONS if baseline.get(cid) == got.get(cid)]
    control_identity_fail = [cid for cid in CONTROLS
                             if cid not in SUPERSEDED_CURRENT and baseline.get(cid) != got.get(cid)]
    before_replay_fail = [cid for cid, want in before_rows.items()
                          if baseline.get(cid) != want]
    after_record_fail = [cid for cid, want in after_rows.items()
                         if got.get(cid) != SUPERSEDED_CURRENT.get(cid, want)]

    mechanism_fail = []
    # REFCORR352 u03. Tidy supplies the implicit item around loose prose.
    if list_tokens(tokens['ul-loose-before-li']) != [
            'explicit_item_start', 'explicit_item_end',
            'explicit_list_start', 'explicit_list_end']:
        mechanism_fail.append('leading-loose-authored-item-sequence')
    if list_tokens(tokens['ul-loose-between-li']) != [
            'explicit_item_start', 'explicit_item_end',
            'explicit_item_start', 'explicit_item_end',
            'explicit_list_start', 'explicit_list_end']:
        mechanism_fail.append('between-loose-two-item-sequence')
    if 'explicit_none_item_start' in list_tokens(tokens['control-no-loose-items']):
        mechanism_fail.append('control-gained-none-item')
    if 'explicit_none_item_start' in list_tokens(tokens['control-whitespace-between-items']):
        mechanism_fail.append('whitespace-gap-gained-none-item')

    chain_fail = []
    snap_bytes = (HERE / BEFORE_FILE).read_bytes()
    proc = subprocess.run(['git', 'show', f'snapshot-108:{BEFORE_REL}'], cwd=ROOT, capture_output=True)
    if proc.returncode != 0 or proc.stdout != snap_bytes:
        chain_fail.append('snapshot-108-copy')
    if hashlib.sha256(snap_bytes).hexdigest() != BEFORE_SHA256:
        chain_fail.append('before-sha256')

    print(f'REFCORR86 pins: {len(CORRECTIONS)} live-backed corrections + {len(VARIATIONS)} mechanism variations + {len(CONTROLS)} nonregression controls')
    print(f'  source hash pins:             {len(cases) - len(source_fail)}/{len(cases)} failures={source_fail}')
    print(f'  expected-render byte pins:    {len(expected) - len(byte_fail)}/{len(expected)} failures={byte_fail}')
    print(f'  frozen evidence validity/SHA: {"pass" if not capture_fail else "fail"} failures={capture_fail}')
    print(f'  exact live fragment oracle:   {"pass" if not live_exact_fail else "fail"} failures={live_exact_fail}')
    print(f'  correction movement:          {len(CORRECTIONS) - len(correction_fail)}/{len(CORRECTIONS)} failures={correction_fail}')
    print(f'  variation movement:           {len(VARIATIONS) - len(variation_fail)}/{len(VARIATIONS)} failures={variation_fail}')
    print(f'  control byte identity:        {len(CONTROLS) - len(control_identity_fail)}/{len(CONTROLS)} failures={control_identity_fail}')
    print(f'  before-render replay pins:    {len(before_rows) - len(before_replay_fail)}/{len(before_rows)} failures={before_replay_fail}')
    print(f'  after-render record pins:     {len(after_rows) - len(after_record_fail)}/{len(after_rows)} failures={after_record_fail}')
    print(f'  token mechanism pins:         {"pass" if not mechanism_fail else "fail"} failures={mechanism_fail}')
    print(f'  before-copy snapshot-108:     {"pass" if not chain_fail else "fail"} failures={chain_fail}')

    if (source_fail or byte_fail or capture_fail or live_exact_fail or correction_fail
            or variation_fail or control_identity_fail or before_replay_fail
            or after_record_fail or mechanism_fail or chain_fail):
        sys.exit(1)


if __name__ == '__main__':
    main()
