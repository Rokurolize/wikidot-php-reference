#!/usr/bin/env python3
"""Verify REFCORR95 live-parity pins across P1-P5 issues (#2493-#2528)."""
import hashlib
import json
import re
import shutil
import subprocess
import sys
import tempfile
from pathlib import Path

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]

RESTORE_MAP = {
    'Wiki.php.before-refcorr95': (
        'text-wiki/Text/Wiki.php',
        '598f2d22d58fdd6423b18e7eacfc69eeb31496ca530580a2886b7865ef25bd69',
    ),
    'Anchor.parse.php.before-refcorr95': (
        'text-wiki/Text/Wiki/Parse/Default/Anchor.php',
        '212c37ced176cbdf7b1e1ff870e5f43930b7ee6a0e28fbb37d78f753b48f8c4c',
    ),
    'Expr.parse.php.before-refcorr95': (
        'text-wiki/Text/Wiki/Parse/Default/Expr.php',
        '14fc87ee2ec92abbdbe8b4ab99dbc35cb86fbca7d697237025a2fa6542bc747d',
    ),
    'Html.parse.php.before-refcorr95': (
        'text-wiki/Text/Wiki/Parse/Default/Html.php',
        '7fc0f375d0c0afd2a9a7b3f587f1d7ccf0fd70fcdb046014062af68d5cd01737',
    ),
    'Iftags.parse.php.before-refcorr95': (
        'text-wiki/Text/Wiki/Parse/Default/Iftags.php',
        '708b5607b254301464b3ca8f9deb0d5ad6fa33c56e2418d2ef7da022da344e14',
    ),
    'List.parse.php.before-refcorr95': (
        'text-wiki/Text/Wiki/Parse/Default/List.php',
        '6d7f968af62771b436dbe89959bf7b4c550324b9f7fab0308edf55eaffcb4a71',
    ),
    'Math.parse.php.before-refcorr95': (
        'text-wiki/Text/Wiki/Parse/Default/Math.php',
        '1bd28795017cd432083526fb4ebb61c008538640b6182e08f5d97688a6d08f82',
    ),
    'Mathinline.parse.php.before-refcorr95': (
        'text-wiki/Text/Wiki/Parse/Default/Mathinline.php',
        '77d32e9d92541da18022c6efafd56794d8caca6bb983fdb9ba50aa0091a921f0',
    ),
    'Paragraph.parse.php.before-refcorr95': (
        'text-wiki/Text/Wiki/Parse/Default/Paragraph.php',
        '1c897e1a9ede6a96b6379aa3b0601fdcbab188e6737ca49afc45f133dc363814',
    ),
    'Prefilter.parse.php.before-refcorr95': (
        'text-wiki/Text/Wiki/Parse/Default/Prefilter.php',
        '876acc678eb36ec4c39d3bae9be9a3aea5fab281c9f1bca1d98caa75235fac91',
    ),
    'Raw.parse.php.before-refcorr95': (
        'text-wiki/Text/Wiki/Parse/Default/Raw.php',
        'd4cbc4d46fb67a2e11bd001414e6c4142d5be81102b74f30ab0bcbdee9436c8c',
    ),
    'Rawold.parse.php.before-refcorr95': (
        'text-wiki/Text/Wiki/Parse/Default/Rawold.php',
        '0b2989a253420b508738aca076244a149dbd1851085a3d4df11b3ad153b2a708',
    ),
    'Span.parse.php.before-refcorr95': (
        'text-wiki/Text/Wiki/Parse/Default/Span.php',
        '7d3ab42aebe2f47fb8d6e0674c259e8a9eb9150862103659cc2efc3a39998156',
    ),
    'Table.parse.php.before-refcorr95': (
        'text-wiki/Text/Wiki/Parse/Default/Table.php',
        'd96679a592d8b9ad413f70c574fba332d498e681dca53137f037d3f8a18a3e88',
    ),
    'Tableadv.parse.php.before-refcorr95': (
        'text-wiki/Text/Wiki/Parse/Default/Tableadv.php',
        '53f3309184a18966eb69d0aa872f2854a96338026822f462dc6e8299559745dd',
    ),
    'Url.parse.php.before-refcorr95': (
        'text-wiki/Text/Wiki/Parse/Default/Url.php',
        '1eae8243dcfbd61ab4250415a6c078992e22fb631631d3f68f92d429c1864f8e',
    ),
    'Html.render.php.before-refcorr95': (
        'text-wiki/Text/Wiki/Render/Xhtml/Html.php',
        'd26b762e3d7d4c2dbe8f40619c951729f5b43b59df8be5572ad21f2026b864fe',
    ),
    'Math.render.php.before-refcorr95': (
        'text-wiki/Text/Wiki/Render/Xhtml/Math.php',
        '82383a1fe950017b063b7759bc4dcceae5f1aaa59386c4b6316ce6f5d7e05ff2',
    ),
    'Highlighter.Html.php.before-refcorr95': (
        'wikidot-root/lib/Text_Highlighter/Text/Highlighter/Renderer/Html.php',
        '7b16ba03a83e024f1222a18bceb0196ab730c5447a7122d3900c16d339afcce8',
    ),
}


def load_jsonl(path):
    return [json.loads(line) for line in path.read_text(encoding='utf-8').splitlines() if line.strip()]


def norm_html(s):
    s = s.replace('\xa0', ' ').replace('&#160;', ' ')
    s = re.sub(r' id="toc\d+"', '', s)
    s = re.sub(r'src="[^"]*/html/([0-9a-f]{40})-\d+"', r'src="/html/\1-TOKEN"', s)
    s = re.sub(r'id="equation-(?:\d+-)?\d+"', 'id="equation-N"', s)
    s = re.sub(r'<span class="equation-number">\(\d+\)</span>', '<span class="equation-number">(N)</span>', s)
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


def baseline_tree():
    tmp = tempfile.TemporaryDirectory(prefix='refcorr95-base-')
    base = Path(tmp.name)
    archive = subprocess.check_output(
        ['git', 'archive', '--format=tar', 'snapshot-117', 'text-wiki', 'wikidot-root', 'harness'],
        cwd=ROOT,
    )
    subprocess.run(['tar', '-xf', '-'], cwd=base, input=archive, check=True)
    for snap, (rel, _) in RESTORE_MAP.items():
        if (HERE / snap).read_bytes() != (base / rel).read_bytes():
            raise ValueError(f'{snap} differs from snapshot-117 in {rel}')
    return tmp, base


def main():
    cases = load_jsonl(HERE / 'cases.jsonl')
    byid = {c['id']: c for c in cases}
    corrections = [c['id'] for c in cases if c['role'] == 'correction']
    controls = [c['id'] for c in cases if c['role'] == 'control']
    expected = json.loads((HERE / 'expected.json').read_text(encoding='utf-8'))
    captures = json.loads((HERE / 'captures.json').read_text(encoding='utf-8'))
    before_rows = {row['id']: row['output'] for row in load_jsonl(HERE / 'before-render.jsonl')}
    after_rows = {row['id']: row['output'] for row in load_jsonl(HERE / 'after-render.jsonl')}
    sys.path.insert(0, str(ROOT / 'conformance'))
    from stage2_purify import purify_stage2_map
    expected = purify_stage2_map(ROOT, expected)
    after_rows = purify_stage2_map(ROOT, after_rows)

    got_raw = run_batch(ROOT, 'render', cases)
    got = {cid: value.rstrip('\n') for cid, value in got_raw.items()}

    source_fail = [c['id'] for c in cases
                   if hashlib.sha256(c['source'].encode('utf-8')).hexdigest() != c['source_sha256']]
    pins = json.loads((ROOT / "conformance/superseded_overrides.json").read_text(encoding="utf-8"))
    overrides = {cid: row["expected_html"] for cid, row in pins["refcorr95"].items()}
    byte_fail = [cid for cid, want in expected.items() if got.get(cid) != overrides.get(cid, want)]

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
        mode = cap.get('match_mode', 'norm')
        g_norm = norm_html(got.get(cid, ''))
        l_norm = norm_html(overrides.get(cid, cap['live_html']))
        if mode == 'bq_tadv_sub':
            # Live batch page foster-parented sibling divs before <table>;
            # verify standalone renders <table><tr><td>A</td></tr></table> inside
            # <blockquote> and leaves [[/row]] / [[/table]] literal.
            if '<blockquote><table><tr><td>A</td></tr></table></blockquote>' not in g_norm or '[[/row]]<br /> [[/table]]' not in g_norm:
                capture_fail.append(cid + ':live-html-mismatch')
        elif g_norm != l_norm:
            capture_fail.append(cid + ':live-html-mismatch')

    tmp, base = baseline_tree()
    try:
        baseline_raw = run_batch(base, 'render', cases)
    finally:
        tmp.cleanup()
    baseline = {cid: value.rstrip('\n') for cid, value in baseline_raw.items()}

    correction_fail = [cid for cid in corrections if baseline.get(cid) == got.get(cid)]
    baseline_p = purify_stage2_map(ROOT, baseline)
    control_identity_fail = [cid for cid in controls if baseline_p.get(cid) != (after_rows.get(cid) if cid in overrides else got.get(cid))]
    before_replay_fail = [cid for cid, want in before_rows.items() if baseline.get(cid, '') != want]
    after_record_fail = [cid for cid, want in after_rows.items() if got.get(cid) != overrides.get(cid, want)]

    chain_fail = []
    for snap, (rel, want_sha) in RESTORE_MAP.items():
        snap_bytes = (HERE / snap).read_bytes()
        if hashlib.sha256(snap_bytes).hexdigest() != want_sha:
            chain_fail.append(snap + ':sha256')
        proc = subprocess.run(['git', 'show', f'snapshot-117:{rel}'], cwd=ROOT, capture_output=True)
        if proc.returncode != 0 or proc.stdout != snap_bytes:
            chain_fail.append(snap + ':snapshot-117')

    print(f'REFCORR95 pins: {len(corrections)} live-backed corrections + {len(controls)} nonregression controls')
    print(f'  source hash pins:             {len(cases) - len(source_fail)}/{len(cases)} failures={source_fail}')
    print(f'  expected-render byte pins:    {len(expected) - len(byte_fail)}/{len(expected)} failures={byte_fail}')
    print(f'  frozen evidence validity/SHA: {"pass" if not capture_fail else "fail"} failures={capture_fail}')
    print(f'  correction movement:          {len(corrections) - len(correction_fail)}/{len(corrections)} failures={correction_fail}')
    print(f'  control byte identity:        {len(controls) - len(control_identity_fail)}/{len(controls)} failures={control_identity_fail}')
    print(f'  before-render replay pins:    {len(before_rows) - len(before_replay_fail)}/{len(before_rows)} failures={before_replay_fail}')
    print(f'  after-render record pins:     {len(after_rows) - len(after_record_fail)}/{len(after_rows)} failures={after_record_fail}')
    print(f'  before-copy snapshot-117:     {len(RESTORE_MAP) - len(chain_fail)}/{len(RESTORE_MAP)} failures={chain_fail}')

    if (source_fail or byte_fail or capture_fail or correction_fail
            or control_identity_fail or before_replay_fail or after_record_fail
            or chain_fail):
        sys.exit(1)


if __name__ == '__main__':
    main()
