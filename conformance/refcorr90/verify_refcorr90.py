#!/usr/bin/env python3
"""Verify REFCORR90 live-parity pins across 10 issues (#2269, #2272, #2274, #2282, #2294, #2296, #2298, #2299, #2300, #2301)."""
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
    'Freelink.parse.php.before-refcorr90': (
        'text-wiki/Text/Wiki/Parse/Default/Freelink.php',
        '81781c89d8ce42eeb3ac90e5b7f4f02caf4ee6470c25356982cac49a772726bd',
    ),
    'Tt.parse.php.before-refcorr90': (
        'text-wiki/Text/Wiki/Parse/Default/Tt.php',
        'ebb13236e326a272717c0aa61225bb97b3e05da3e1c062a4a00c0565e91ac9b1',
    ),
    'Raw.parse.php.before-refcorr90': (
        'text-wiki/Text/Wiki/Parse/Default/Raw.php',
        '9aacfbb3a946613dda2e95fd4077aff17b4dc8423bdefb1c99b2b78b3a93e529',
    ),
    'Code.render.php.before-refcorr90': (
        'text-wiki/Text/Wiki/Render/Xhtml/Code.php',
        'f303bc05d355c603c6e897d7c4aef36541666b4191b0f3dad1ea1e66d74aec8f',
    ),
    'Anchor.parse.php.before-refcorr90': (
        'text-wiki/Text/Wiki/Parse/Default/Anchor.php',
        '02d580fe8debe40c27b1a3f719597619bd66ad3e1a26e41eb21474bc37ac0aa2',
    ),
    'Colortext.parse.php.before-refcorr90': (
        'text-wiki/Text/Wiki/Parse/Default/Colortext.php',
        '1b93405e9dba4ce9a4ea8f49fb4a26462c025e2596fbbc294c0a1dc4eb5c0893',
    ),
    'Tighten.parse.php.before-refcorr90': (
        'text-wiki/Text/Wiki/Parse/Default/Tighten.php',
        '7a4bc75beb9b6b0921d0788dd19cf8b8cc0e747c991c25eacbcb15c223942d45',
    ),
    'Tableadv.parse.php.before-refcorr90': (
        'text-wiki/Text/Wiki/Parse/Default/Tableadv.php',
        '1936084ace429164b07ea8187923a1083bd4183c7af4db16fd26087cdba104b2',
    ),
    'Image.parse.php.before-refcorr90': (
        'text-wiki/Text/Wiki/Parse/Default/Image.php',
        '804dcef7d8167701abb986039632e4b06695ff8f05b724317f15dffd290700ba',
    ),
    'Paragraph.parse.php.before-refcorr90': (
        'text-wiki/Text/Wiki/Parse/Default/Paragraph.php',
        '37802652a741c57a56163bbf0d5b030edbc6cca3989e224cbf2d6e87806b8ae3',
    ),
    'List.parse.php.before-refcorr90': (
        'text-wiki/Text/Wiki/Parse/Default/List.php',
        '2c897983fdb86c38673acd07f38f8546362a9a8c5741a209d2148810dc4e31cf',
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
    tmp = tempfile.TemporaryDirectory(prefix='refcorr90-base-')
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
    # REFCORR122 addendum: the 5 uppercase/mixed-case opaque-scheme freelink
    # cases (#2269) omit class="newpage" on live Wikidot (confirmed by this
    # round's own frozen captures.json, previously masked via strip_newpage).
    # Keep expected.json and after-render.jsonl untouched as historical
    # provenance and reconcile those 5 pins here.
    REFCORR122_OMITS_NEWPAGE = {
        '2269-mailto-upper', '2269-tel-mixed', '2269-news-upper',
        '2269-mailto-label', '2269-sms-upper',
    }
    def _reconcile_122(cid, want):
        return want.replace(' class="newpage"', '') if cid in REFCORR122_OMITS_NEWPAGE else want
    byte_fail = [cid for cid, want in expected.items() if got.get(cid) != _reconcile_122(cid, want)]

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

    tmp, base = baseline_tree()
    try:
        baseline_raw = run_batch(base, 'render', cases)
        baseline_stage1 = {cid: v.rstrip('\n') for cid, v in run_batch(base, 'render-raw', cases).items()}
    finally:
        tmp.cleanup()
    baseline = {cid: value.rstrip('\n') for cid, value in baseline_raw.items()}
    got_stage1 = {cid: value.rstrip('\n') for cid, value in run_batch(ROOT, 'render-raw', cases).items()}

    # REFCORR95 addendum (#2501): scored [[span_]] tokenization moved into
    # Span.php (before Div/Center), so restoring only Paragraph.php.before-refcorr90
    # in this baseline replay still runs the REFCORR95 Span.php rule. Keep all
    # before/after/expected/token pins intact and skip only the stale baseline diff.
    REFCORR95_MOVED_TO_SPAN = {'2299-span-scored-nested'}
    correction_fail = [cid for cid in corrections
                       if cid not in REFCORR95_MOVED_TO_SPAN and baseline.get(cid) == got.get(cid) and baseline_stage1.get(cid) == got_stage1.get(cid)]
    variation_fail = [cid for cid in variations if baseline.get(cid) == got.get(cid) and baseline_stage1.get(cid) == got_stage1.get(cid)]
    control_identity_fail = [cid for cid in controls if baseline.get(cid) != got.get(cid)]
    before_replay_fail = [cid for cid, want in before_rows.items()
                          if cid not in REFCORR95_MOVED_TO_SPAN and baseline.get(cid) != want]
    after_record_fail = [cid for cid, want in after_rows.items() if got.get(cid) != _reconcile_122(cid, want)]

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

    chain_fail = []
    for snap, (rel, want_sha) in RESTORE_MAP.items():
        snap_bytes = (HERE / snap).read_bytes()
        if hashlib.sha256(snap_bytes).hexdigest() != want_sha:
            chain_fail.append(snap + ':sha256')
        proc = subprocess.run(['git', 'show', f'snapshot-112:{rel}'], cwd=ROOT, capture_output=True)
        if proc.returncode != 0 or proc.stdout != snap_bytes:
            chain_fail.append(snap + ':snapshot-112')

    print(f'REFCORR90 pins: {len(corrections)} live-backed corrections + {len(variations)} mechanism variations + {len(controls)} nonregression controls')
    print(f'  source hash pins:             {len(cases) - len(source_fail)}/{len(cases)} failures={source_fail}')
    print(f'  expected-render byte pins:    {len(expected) - len(byte_fail)}/{len(expected)} failures={byte_fail}')
    print(f'  frozen evidence validity/SHA: {"pass" if not capture_fail else "fail"} failures={capture_fail}')
    print(f'  correction movement:          {len(corrections) - len(correction_fail)}/{len(corrections)} failures={correction_fail}')
    print(f'  variation movement:           {len(variations) - len(variation_fail)}/{len(variations)} failures={variation_fail}')
    print(f'  control byte identity:        {len(controls) - len(control_identity_fail)}/{len(controls)} failures={control_identity_fail}')
    print(f'  before-render replay pins:    {len(before_rows) - len(before_replay_fail)}/{len(before_rows)} failures={before_replay_fail}')
    print(f'  after-render record pins:     {len(after_rows) - len(after_record_fail)}/{len(after_rows)} failures={after_record_fail}')
    print(f'  token mechanism pins:         {"pass" if not mechanism_fail else "fail"} failures={mechanism_fail}')
    print(f'  before-copy snapshot-112:     {len(RESTORE_MAP) - len(chain_fail)}/{len(RESTORE_MAP)} failures={chain_fail}')

    if (source_fail or byte_fail or capture_fail or correction_fail or variation_fail
            or control_identity_fail or before_replay_fail or after_record_fail
            or mechanism_fail or chain_fail):
        sys.exit(1)


if __name__ == '__main__':
    main()
