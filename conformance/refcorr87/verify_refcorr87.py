#!/usr/bin/env python3
"""Verify REFCORR87 live-audit pins (#2162, #2184, #2190, #2195)."""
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
    'Mathinline.parse.php.before-refcorr87': (
        'text-wiki/Text/Wiki/Parse/Default/Mathinline.php',
        'b2a0a8caff64eb593d95f4086a1fe21d08db30da1a3af602a4930506fc177738',
    ),
    'Image.parse.php.before-refcorr87': (
        'text-wiki/Text/Wiki/Parse/Default/Image.php',
        '544da4f37e8ad8da663a9435c9bbc78d50f22653e3b9b89c112307d62e0fbf45',
    ),
    'Iframe.render.php.before-refcorr87': (
        'text-wiki/Text/Wiki/Render/Xhtml/Iframe.php',
        'd4c23ac70adf22f3f916a8e3965b50520e09ba960c700168716b4e54cea6d25e',
    ),
    'Paragraph.parse.php.before-refcorr87': (
        'text-wiki/Text/Wiki/Parse/Default/Paragraph.php',
        'ec055c3a2b180877a9fcae8062f32c289218f7359318f69aa6f37abcda68066b',
    ),
    'Wiki.php.before-refcorr87': (
        'text-wiki/Text/Wiki.php',
        'ede25b888211194af5938a6d5d1cb895095895325b8acd46b647c696a44d96ec',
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
    tmp = tempfile.TemporaryDirectory(prefix='refcorr87-base-')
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
    from stage2_purify import purify_stage2_map
    expected = purify_stage2_map(ROOT, expected)
    after_rows = purify_stage2_map(ROOT, after_rows)

    got_raw = run_batch(ROOT, 'render', cases)
    got = {cid: value.rstrip('\n') for cid, value in got_raw.items()}
    tokens = run_batch(ROOT, 'tokens', cases)

    source_fail = [c['id'] for c in cases
                   if hashlib.sha256(c['source'].encode('utf-8')).hexdigest() != c['source_sha256']]
    # Port of 54fa9c031c94 (#2184): snapshot-110's expected.json/captures.json/after-render.jsonl
    # omitted the terminator newline before <br /> on the two-run no-[[li]] explicit list.
    # Keep historical snapshot-110 files untouched as provenance and verify current output
    # against the frozen root capture (ftml-c-root-two-captures.json, html_sha256 1b2fc2d3...).
    SUPERSEDED_54FA9C03 = {
        '2184-ul-noli-two-runs': '<ul>\n<li style="list-style: none">firstsecond</li>\n</ul>\n<br />',
        'variation-ol-noli-two-runs': '<ol>\n<li style="list-style: none">firstsecond</li>\n</ol>\n<br />',
    }
    # REFCORR134 addendum: Rokurolize/wikidot-php-reference#236 proves on live
    # Wikidot (`w41-s6-38`..`w41-s6-41`, `w41-s6-28`) that a [[footnote]]
    # swallowed inside suppressed `[[$ ... $]]` keeps its already-emitted
    # `<div class="footnotes-footer">` entry (Footnote/Footnoteblock run before
    # Mathinline). Keep historical snapshot-110 files untouched as provenance.
    SUPERSEDED_REFCORR134 = {
        '2162-math-footnote-no-footer': (
            '<p><span class="math-inline">$$</span></p>\n'
            '<div class="footnotes-footer">\n'
            '<div class="title">Footnotes</div>\n'
            '<div class="footnote-footer" id="footnote-1">'
            '<a href="javascript:;" onclick="WIKIDOT.page.utils.scrollToReference(\'footnoteref-1\')">1</a>. f'
            '</div>\n</div>'
        ),
    }
    SUPERSEDED = {
        **SUPERSEDED_54FA9C03,
        **SUPERSEDED_REFCORR134,
    }
    byte_fail = [cid for cid, want in expected.items()
                 if got.get(cid) != SUPERSEDED.get(cid, want)]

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
        if got.get(cid) != SUPERSEDED.get(cid, cap['live_html']):
            capture_fail.append(cid + ':live-html-mismatch')

    tmp, base = baseline_tree()
    try:
        baseline_raw = run_batch(base, 'render', cases)
    finally:
        tmp.cleanup()
    baseline = {cid: value.rstrip('\n') for cid, value in baseline_raw.items()}

    correction_fail = [cid for cid in corrections if baseline.get(cid) == got.get(cid)]
    variation_fail = [cid for cid in variations if baseline.get(cid) == got.get(cid)]
    baseline_p = purify_stage2_map(ROOT, baseline)
    control_identity_fail = [cid for cid in controls if baseline_p.get(cid) != got.get(cid)]
    before_replay_fail = [cid for cid, want in before_rows.items() if baseline.get(cid) != want]
    after_record_fail = [cid for cid, want in after_rows.items()
                         if got.get(cid) != SUPERSEDED.get(cid, want)]

    mechanism_fail = []
    # Mathinline suppression token check
    for cid in ('2162-math-span', '2162-math-size', '2162-math-iframe',
                '2162-math-file', '2162-math-embed', '2162-math-table-pipes'):
        toks = json.loads(tokens[cid])
        math_toks = [v[1] for v in toks.values() if isinstance(v, list) and v[0] == 'Mathinline']
        if math_toks != [{'content': ''}]:
            mechanism_fail.append(f'{cid}:math-tokens={math_toks}')
    # REFCORR134 (#236): Footnote swallowed inside suppressed inline math
    # preserves its already-emitted Footnotes footer on live Wikidot.
    if 'footnotes-footer' not in got['2162-math-footnote-no-footer']:
        mechanism_fail.append('2162-math-footnote-footer-missing')
    if 'footnotes-footer' not in got['control-footnote-outside-math']:
        mechanism_fail.append('control-footnote-footer-lost')
    # Image internal leading-space token check
    img_toks = [v[1] for v in json.loads(tokens['2190-image-link-leading-space']).values()
                if isinstance(v, list) and v[0] == 'Image']
    if not img_toks or img_toks[0].get('attr', {}).get('link') != ' x':
        mechanism_fail.append(f'2190-image-token={img_toks}')
    # Explicit no-li two-run has no Paragraph tokens
    noli2_para = [v for v in json.loads(tokens['2184-ul-noli-two-runs']).values()
                  if isinstance(v, list) and v[0] == 'Paragraph']
    if noli2_para:
        mechanism_fail.append(f'2184-two-run-wrapped={noli2_para}')
    # Explicit no-li three-run wraps only interior t2 in one Paragraph pair
    noli3_para = [v[1].get('type') for v in json.loads(tokens['2184-ul-noli-three-runs']).values()
                  if isinstance(v, list) and v[0] == 'Paragraph']
    if noli3_para != ['start', 'end']:
        mechanism_fail.append(f'2184-three-run-para={noli3_para}')

    chain_fail = []
    for snap, (rel, want_sha) in RESTORE_MAP.items():
        snap_bytes = (HERE / snap).read_bytes()
        if hashlib.sha256(snap_bytes).hexdigest() != want_sha:
            chain_fail.append(snap + ':sha256')
        proc = subprocess.run(['git', 'show', f'snapshot-109:{rel}'], cwd=ROOT, capture_output=True)
        if proc.returncode != 0 or proc.stdout != snap_bytes:
            chain_fail.append(snap + ':snapshot-109')

    print(f'REFCORR87 pins: {len(corrections)} live-backed corrections + {len(variations)} mechanism variations + {len(controls)} nonregression controls')
    print(f'  source hash pins:             {len(cases) - len(source_fail)}/{len(cases)} failures={source_fail}')
    print(f'  expected-render byte pins:    {len(expected) - len(byte_fail)}/{len(expected)} failures={byte_fail}')
    print(f'  frozen evidence validity/SHA: {"pass" if not capture_fail else "fail"} failures={capture_fail}')
    print(f'  correction movement:          {len(corrections) - len(correction_fail)}/{len(corrections)} failures={correction_fail}')
    print(f'  variation movement:           {len(variations) - len(variation_fail)}/{len(variations)} failures={variation_fail}')
    print(f'  control byte identity:        {len(controls) - len(control_identity_fail)}/{len(controls)} failures={control_identity_fail}')
    print(f'  before-render replay pins:    {len(before_rows) - len(before_replay_fail)}/{len(before_rows)} failures={before_replay_fail}')
    print(f'  after-render record pins:     {len(after_rows) - len(after_record_fail)}/{len(after_rows)} failures={after_record_fail}')
    print(f'  token mechanism pins:         {"pass" if not mechanism_fail else "fail"} failures={mechanism_fail}')
    print(f'  before-copy snapshot-109:     {len(RESTORE_MAP) - len(chain_fail)}/{len(RESTORE_MAP)} failures={chain_fail}')

    if (source_fail or byte_fail or capture_fail or correction_fail or variation_fail
            or control_identity_fail or before_replay_fail or after_record_fail
            or mechanism_fail or chain_fail):
        sys.exit(1)


if __name__ == '__main__':
    main()
