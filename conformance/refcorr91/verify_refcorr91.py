#!/usr/bin/env python3
"""Verify REFCORR91 live-parity pins across #2338, #2339, #2342 (10 J7 Expr/Ifexpr behaviors), and #2343."""
import hashlib
import json
import shutil
import subprocess
import sys
import tempfile
from pathlib import Path

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]

RESTORE_MAP = {
    'Iftags.parse.php.before-refcorr91': (
        'text-wiki/Text/Wiki/Parse/Default/Iftags.php',
        '00410769b17d5b830f8233ad36fad185979d79988215e8bf8e4be58ae1328573',
    ),
    'Expr.parse.php.before-refcorr91': (
        'text-wiki/Text/Wiki/Parse/Default/Expr.php',
        '7b05b97c09096c32b1cf7f465caf31a21091afc53977f45c6956bf94a9b0181b',
    ),
    'Paragraph.parse.php.before-refcorr91': (
        'text-wiki/Text/Wiki/Parse/Default/Paragraph.php',
        'ec77e43963df9e3e7dcb7cb681504ed0a6d54ce2391906d5e1e9d5b748d147b2',
    ),
}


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
    tmp = tempfile.TemporaryDirectory(prefix='refcorr91-base-')
    base = Path(tmp.name)
    for name in ('text-wiki', 'harness', 'wikidot-root'):
        shutil.copytree(ROOT / name, base / name)
    for snap, (rel, _) in RESTORE_MAP.items():
        shutil.copyfile(HERE / snap, base / rel)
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

    got_raw = run_batch(ROOT, 'render', cases)
    got = {cid: value.rstrip('\n') for cid, value in got_raw.items()}
    tokens = run_batch(ROOT, 'tokens', cases)

    source_fail = [c['id'] for c in cases
                   if hashlib.sha256(c['source'].encode('utf-8')).hexdigest() != c['source_sha256']]
    # REFCORR102 addendum (#130): var-2342-expr-rparen-const (`[[#expr (2)PI]]`)
    # was an unverified mechanism variation in REFCORR91, subsequently superseded
    # by saved-page live evidence in Rokurolize/wikidot-php-reference#130
    # (sandbox-for-codex.wikidot.com/ad7-preproc-20261208-224833-d06a6b09,
    # rev 0 / revision_id 1548887079): live Wikidot does NOT insert implicit `*`
    # between `)` and constants, producing a stack error. Keep expected.json and
    # before/after-render.jsonl untouched as historical snapshot-114 provenance.
    SUPERSEDED_REFCORR102 = {
        'var-2342-expr-rparen-const': '<p>run-time error: too many values in the stack</p>',
        # REFCORR291 addendum (#836): var-2339-max-trailing-comma (`[[#expr max(-5,)]]`)
        # was an unverified mechanism variation in REFCORR91, superseded by saved-page
        # live evidence in conformance/refcorr291 (w159-rc291-03): live pops null on
        # stack underflow and PHP max([null, -5.0]) yields -5.
        'var-2339-max-trailing-comma': '<p>-5</p>',
    }
    byte_fail = [cid for cid, want in expected.items()
                 if got.get(cid) != SUPERSEDED_REFCORR102.get(cid, want)]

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
        if got.get(cid, '') != cap['live_html']:
            capture_fail.append(cid + ':live-html-mismatch')

    tmp, base = baseline_tree()
    try:
        baseline_raw = run_batch(base, 'render', cases)
    finally:
        tmp.cleanup()
    baseline = {cid: value.rstrip('\n') for cid, value in baseline_raw.items()}

    correction_fail = [cid for cid in corrections if baseline.get(cid) == got.get(cid)]
    variation_fail = [cid for cid in variations
                      if cid not in SUPERSEDED_REFCORR102 and baseline.get(cid) == got.get(cid)]
    control_identity_fail = [cid for cid in controls if baseline.get(cid) != got.get(cid)]
    before_replay_fail = [cid for cid, want in before_rows.items() if baseline.get(cid) != want]
    after_record_fail = [cid for cid, want in after_rows.items()
                         if got.get(cid) != SUPERSEDED_REFCORR102.get(cid, want)]

    mechanism_fail = []
    # #2343: blk-span-id-and-block-child allocates 3 Paragraph pairs (the third wraps </div><br /></span>)
    p_starts = [v for v in json.loads(tokens['blk-span-id-and-block-child']).values()
                if isinstance(v, list) and v[0] == 'Paragraph' and v[1].get('type') == 'start']
    if len(p_starts) != 3:
        mechanism_fail.append(f'2343-paragraph-starts={len(p_starts)}')

    chain_fail = []
    for snap, (rel, want_sha) in RESTORE_MAP.items():
        snap_bytes = (HERE / snap).read_bytes()
        if hashlib.sha256(snap_bytes).hexdigest() != want_sha:
            chain_fail.append(snap + ':sha256')
        proc = subprocess.run(['git', 'show', f'snapshot-113:{rel}'], cwd=ROOT, capture_output=True)
        if proc.returncode != 0 or proc.stdout != snap_bytes:
            chain_fail.append(snap + ':snapshot-113')

    print(f'REFCORR91 pins: {len(corrections)} live-backed corrections + {len(variations)} mechanism variations + {len(controls)} nonregression controls')
    print(f'  source hash pins:             {len(cases) - len(source_fail)}/{len(cases)} failures={source_fail}')
    print(f'  expected-render byte pins:    {len(expected) - len(byte_fail)}/{len(expected)} failures={byte_fail}')
    print(f'  frozen evidence validity/SHA: {"pass" if not capture_fail else "fail"} failures={capture_fail}')
    print(f'  correction movement:          {len(corrections) - len(correction_fail)}/{len(corrections)} failures={correction_fail}')
    print(f'  variation movement:           {len(variations) - len(variation_fail)}/{len(variations)} failures={variation_fail}')
    print(f'  control byte identity:        {len(controls) - len(control_identity_fail)}/{len(controls)} failures={control_identity_fail}')
    print(f'  before-render replay pins:    {len(before_rows) - len(before_replay_fail)}/{len(before_rows)} failures={before_replay_fail}')
    print(f'  after-render record pins:     {len(after_rows) - len(after_record_fail)}/{len(after_rows)} failures={after_record_fail}')
    print(f'  token mechanism pins:         {"pass" if not mechanism_fail else "fail"} failures={mechanism_fail}')
    print(f'  before-copy snapshot-113:     {len(RESTORE_MAP) - len(chain_fail)}/{len(RESTORE_MAP)} failures={chain_fail}')

    if (source_fail or byte_fail or capture_fail or correction_fail or variation_fail
            or control_identity_fail or before_replay_fail or after_record_fail
            or mechanism_fail or chain_fail):
        sys.exit(1)


if __name__ == '__main__':
    main()
