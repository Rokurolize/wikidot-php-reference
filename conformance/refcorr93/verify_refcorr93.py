#!/usr/bin/env python3
"""Verify REFCORR93 live-parity pins across L2/L3 issues #2393-#2401."""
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
    'Iftags.parse.php.before-refcorr93': (
        'text-wiki/Text/Wiki/Parse/Default/Iftags.php',
        'c47602a24323058cc8e450588c0e1dfda0357eb8e132c7125e45e8fd6fa6160f',
    ),
    'Form.parse.php.before-refcorr93': (
        'text-wiki/Text/Wiki/Parse/Default/Form.php',
        'cde34fee2c6c4d7543e6013e27b32879f36716b91ac399a0db42a4050e6246bb',
    ),
    'Size.parse.php.before-refcorr93': (
        'text-wiki/Text/Wiki/Parse/Default/Size.php',
        'be5d37f63dd4f9ac56e457d65f5e93cbd5ac355b57b91fdc195289e5ae58435f',
    ),
    'Heading.parse.php.before-refcorr93': (
        'text-wiki/Text/Wiki/Parse/Default/Heading.php',
        '35cc6e575d780d8878dede50f2d270595b5b75fca348245077e746d7b0150b8d',
    ),
    'Anchor.parse.php.before-refcorr93': (
        'text-wiki/Text/Wiki/Parse/Default/Anchor.php',
        '04c5468ea15d161db8bdc32df7f144584b02b7785a61b06bbe87102761a979fd',
    ),
    'List.parse.php.before-refcorr93': (
        'text-wiki/Text/Wiki/Parse/Default/List.php',
        '1249b1a5933e6582d23130807f13d22bed7885528fe681c8ce3f492ea179846c',
    ),
    'Embed.render.php.before-refcorr93': (
        'text-wiki/Text/Wiki/Render/Xhtml/Embed.php',
        '746ef20ed89f2d8820b16503de4b3ad2fed8762dbd5529df9e2b161ca600890f',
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
    tmp = tempfile.TemporaryDirectory(prefix='refcorr93-base-')
    base = Path(tmp.name)
    archive = subprocess.check_output(
        ['git', 'archive', '--format=tar', 'snapshot-115', 'text-wiki', 'wikidot-root', 'harness'],
        cwd=ROOT,
    )
    subprocess.run(['tar', '-xf', '-'], cwd=base, input=archive, check=True)
    for snap, (rel, _) in RESTORE_MAP.items():
        if (HERE / snap).read_bytes() != (base / rel).read_bytes():
            raise ValueError(f'{snap} differs from snapshot-115 in {rel}')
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
    from stage2_purify import purify_stage2_map, purify_stage2_str
    expected = purify_stage2_map(ROOT, expected)
    before_rows = purify_stage2_map(ROOT, before_rows)
    after_rows = purify_stage2_map(ROOT, after_rows)

    got_raw = run_batch(ROOT, 'render', cases)
    got = {cid: value.rstrip('\n') for cid, value in got_raw.items()}

    source_fail = [c['id'] for c in cases
                   if hashlib.sha256(c['source'].encode('utf-8')).hexdigest() != c['source_sha256']]
    # REFCORR94 addendum: Rokurolize/ftml#2448 proves via isolated saved-page
    # captures (gate2258-sizeiso-20261208-043917-b7a48515 and
    # ftml-dom-a-size-two-20261208-021143-c6e9367a) that leading/trailing
    # newlines around the [[size ...]] argument are accepted by live Wikidot
    # (`<p><span style="font-size:2em;">x</span></p>`); the refcorr93 batch
    # page was shadowed by earlier unclosed `s5` (`[[size 2\nem]]`). Keep
    # expected.json, captures.json, and after-render.jsonl untouched as
    # snapshot-116 provenance.
    SUPERSEDED_REFCORR94 = {
        'i2395-size-leading-nl': '<p><span style="font-size:2em;">x</span></p>',
        'i2395-size-trailing-nl': '<p><span style="font-size:2em;">x</span></p>',
    }
    # REFCORR107 (S02) addendum: live Wikidot captures (embed/captures::p17,
    # probes2::se02/se04/se06) confirm rejected javascript:/vbscript: [[embed]]
    # renders "" rather than Stage 1 <p></p>. Keep expected.json and
    # after-render.jsonl untouched as historical snapshot-116 provenance.
    SUPERSEDED_REFCORR107 = {
        'var-2401-embed-hex-entity-js': '',
    }
    # REFCORR194 (#431) addendum: live Wikidot saved pages (`w75-s7-min-05`,
    # `w76-s4-c01..c05`) confirm numbered whitespace-only heading lines emit
    # `<hN id="tocN"></h1>` in the body. Keep historical snapshot-116 files
    # untouched and reconcile `i2396-empty-h2` / `i2396-empty-h6` here.
    SUPERSEDED_REFCORR194 = {
        'i2396-empty-h2': '<h2 id="toc0"></h2>',
        'i2396-empty-h6': '<h6 id="toc0"></h6>',
    }
    SUPERSEDED_CURRENT = {**SUPERSEDED_REFCORR94, **SUPERSEDED_REFCORR107, **SUPERSEDED_REFCORR194}
    byte_fail = [cid for cid, want in expected.items() if got.get(cid) != SUPERSEDED_CURRENT.get(cid, want)]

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
        if cid not in SUPERSEDED_REFCORR94 and cid not in SUPERSEDED_REFCORR194 and got.get(cid, '') != purify_stage2_str(ROOT, cap['live_html']):
            capture_fail.append(cid + ':live-html-mismatch')

    tmp, base = baseline_tree()
    try:
        baseline_raw = run_batch(base, 'render', cases)
    finally:
        tmp.cleanup()
    baseline = purify_stage2_map(ROOT, {cid: value.rstrip('\n') for cid, value in baseline_raw.items()})

    correction_fail = [cid for cid in corrections if cid not in SUPERSEDED_REFCORR94 and cid not in SUPERSEDED_REFCORR194 and baseline.get(cid) == got.get(cid)]
    variation_fail = [cid for cid in variations if baseline.get(cid) == got.get(cid)]
    control_identity_fail = [cid for cid in controls if baseline.get(cid) != got.get(cid)]
    before_replay_fail = [cid for cid, want in before_rows.items() if baseline.get(cid) != want]
    after_record_fail = [cid for cid, want in after_rows.items() if got.get(cid) != SUPERSEDED_CURRENT.get(cid, want)]

    chain_fail = []
    for snap, (rel, want_sha) in RESTORE_MAP.items():
        snap_bytes = (HERE / snap).read_bytes()
        if hashlib.sha256(snap_bytes).hexdigest() != want_sha:
            chain_fail.append(snap + ':sha256')
        proc = subprocess.run(['git', 'show', f'snapshot-115:{rel}'], cwd=ROOT, capture_output=True)
        if proc.returncode != 0 or proc.stdout != snap_bytes:
            chain_fail.append(snap + ':snapshot-115')

    print(f'REFCORR93 pins: {len(corrections)} live-backed corrections + {len(variations)} mechanism variations + {len(controls)} nonregression controls')
    print(f'  source hash pins:             {len(cases) - len(source_fail)}/{len(cases)} failures={source_fail}')
    print(f'  expected-render byte pins:    {len(expected) - len(byte_fail)}/{len(expected)} failures={byte_fail}')
    print(f'  frozen evidence validity/SHA: {"pass" if not capture_fail else "fail"} failures={capture_fail}')
    print(f'  correction movement:          {len(corrections) - len(correction_fail)}/{len(corrections)} failures={correction_fail}')
    print(f'  variation movement:           {len(variations) - len(variation_fail)}/{len(variations)} failures={variation_fail}')
    print(f'  control byte identity:        {len(controls) - len(control_identity_fail)}/{len(controls)} failures={control_identity_fail}')
    print(f'  before-render replay pins:    {len(before_rows) - len(before_replay_fail)}/{len(before_rows)} failures={before_replay_fail}')
    print(f'  after-render record pins:     {len(after_rows) - len(after_record_fail)}/{len(after_rows)} failures={after_record_fail}')
    print(f'  before-copy snapshot-115:     {len(RESTORE_MAP) - len(chain_fail)}/{len(RESTORE_MAP)} failures={chain_fail}')

    if (source_fail or byte_fail or capture_fail or correction_fail or variation_fail
            or control_identity_fail or before_replay_fail or after_record_fail
            or chain_fail):
        sys.exit(1)


if __name__ == '__main__':
    main()
