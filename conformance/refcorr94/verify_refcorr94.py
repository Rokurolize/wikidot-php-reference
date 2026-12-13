#!/usr/bin/env python3
"""Verify REFCORR94 live-parity pins across N2/N3/N10 issues #2448-#2462."""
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
    'Size.parse.php.before-refcorr94': (
        'text-wiki/Text/Wiki/Parse/Default/Size.php',
        'd916cef11fb570368216c188764b383ace489e371044efd288268e97d7b060c9',
    ),
    'Span.parse.php.before-refcorr94': (
        'text-wiki/Text/Wiki/Parse/Default/Span.php',
        'd2a161a7de968bdb4bd6fc16913fb016e26b4168bc5a3a2060dc0736c7bf9eef',
    ),
    'Freelink.parse.php.before-refcorr94': (
        'text-wiki/Text/Wiki/Parse/Default/Freelink.php',
        '164b9de955f30595467796812a8930b3dcfb09c73e872dc997110fa3cd40ea11',
    ),
    'User.render.php.before-refcorr94': (
        'text-wiki/Text/Wiki/Render/Xhtml/User.php',
        '3353515b155e67cfeb17de3ef3034f9092c2bf46133cb8beab44f815768b2fa9',
    ),
    'Html.parse.php.before-refcorr94': (
        'text-wiki/Text/Wiki/Parse/Default/Html.php',
        'b0ea81846b598cbf6b8e04c140209d16fac3c8188bc0292fbc87ce7ee8eb7129',
    ),
    'Anchor.parse.php.before-refcorr94': (
        'text-wiki/Text/Wiki/Parse/Default/Anchor.php',
        'dc6fae6034f43d45bae0a83a2f83cd5ae864bf3b6feb2737d0bcba364a489b61',
    ),
    'List.parse.php.before-refcorr94': (
        'text-wiki/Text/Wiki/Parse/Default/List.php',
        '507ddc14953f98f21d3ee74bb52b5c6909cc86c767a3c16fbc30f6876a4aca1d',
    ),
    'Paragraph.parse.php.before-refcorr94': (
        'text-wiki/Text/Wiki/Parse/Default/Paragraph.php',
        'e796f14dee7e92607ff47412de2f3265e1419a44faa920421b02292dd4ce1023',
    ),
}


def load_jsonl(path):
    return [json.loads(line) for line in path.read_text(encoding='utf-8').splitlines() if line.strip()]


def norm_html(s):
    s = re.sub(r' id="toc\d+"', '', s)
    s = re.sub(r'src="[^"]*/html/([0-9a-f]{40})-\d+"', r'src="/html/\1-TOKEN"', s)
    s = re.sub(r'>\s+<', '><', s.strip())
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
    tmp = tempfile.TemporaryDirectory(prefix='refcorr94-base-')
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

    source_fail = [c['id'] for c in cases
                   if hashlib.sha256(c['source'].encode('utf-8')).hexdigest() != c['source_sha256']]
    # REFCORR96 addendum: Rokurolize/ftml#2568 proves on standalone single-case
    # saved live pages (ftml-anchor-exact-20261207-104204-plain-one-close-start-79866b71)
    # that unclosed inner `[[a...]]` openers stay literal rather than splitting
    # into sibling <a> elements (REFCORR94's batch capture was cross-contaminated).
    # Keep expected.json, captures.json, and after-render.jsonl untouched as
    # historical snapshot-117 provenance.
    SUPERSEDED_REFCORR96 = {
        'i2458-anchor-one-close': '<p><a href="/A">x[[a href=&quot;/B&quot;]]y</a></p>',
        'i2458-anchor-space-one-close': '<p><a href="/A">x [[a href=&quot;/B&quot;]]y</a></p>',
        # REFCORR336 addendum: standalone live page (refcorr336-05) proves 3-deep
        # mid-line matched nested [[a]] splits into sibling <a> elements; REFCORR94's
        # batch capture was cross-contaminated because the two preceding unclosed
        # i2458 cases on the same batch page consumed this case's extra [[/a]] closers.
        'i2458-anchor-three-deep-midline': '<p>x <a href="/1">a</a> <a href="/2">b</a> <a href="/3">c</a> d e</p>',
    }
    byte_fail = [cid for cid, want in expected.items() if got.get(cid) != SUPERSEDED_REFCORR96.get(cid, want)]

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
        if cid not in SUPERSEDED_REFCORR96 and norm_html(got.get(cid, '')) != norm_html(cap['live_html']):
            capture_fail.append(cid + ':live-html-mismatch')

    tmp, base = baseline_tree()
    try:
        baseline_raw = run_batch(base, 'render', cases)
    finally:
        tmp.cleanup()
    baseline = {cid: value.rstrip('\n') for cid, value in baseline_raw.items()}

    correction_fail = [cid for cid in corrections if cid not in SUPERSEDED_REFCORR96 and baseline.get(cid) == got.get(cid)]
    control_identity_fail = [cid for cid in controls if baseline.get(cid) != got.get(cid)]
    # User-avatar parity addendum: harness/ozone-stubs.php fixed double-escaped
    # &amp;amp;size=small&amp;amp;timestamp=0 -> &amp;size=small&amp;timestamp=0;
    # keep before-render.jsonl untouched as historical provenance and reconcile here.
    def _reconcile_avatar(s):
        return s.replace('&amp;amp;size=small&amp;amp;timestamp=0', '&amp;size=small&amp;timestamp=0')
    before_replay_fail = [cid for cid, want in before_rows.items() if baseline.get(cid) != _reconcile_avatar(want)]
    after_record_fail = [cid for cid, want in after_rows.items() if got.get(cid) != SUPERSEDED_REFCORR96.get(cid, want)]

    chain_fail = []
    for snap, (rel, want_sha) in RESTORE_MAP.items():
        snap_bytes = (HERE / snap).read_bytes()
        if hashlib.sha256(snap_bytes).hexdigest() != want_sha:
            chain_fail.append(snap + ':sha256')
        proc = subprocess.run(['git', 'show', f'snapshot-116:{rel}'], cwd=ROOT, capture_output=True)
        if proc.returncode != 0 or proc.stdout != snap_bytes:
            chain_fail.append(snap + ':snapshot-116')

    print(f'REFCORR94 pins: {len(corrections)} live-backed corrections + {len(controls)} nonregression controls')
    print(f'  source hash pins:             {len(cases) - len(source_fail)}/{len(cases)} failures={source_fail}')
    print(f'  expected-render byte pins:    {len(expected) - len(byte_fail)}/{len(expected)} failures={byte_fail}')
    print(f'  frozen evidence validity/SHA: {"pass" if not capture_fail else "fail"} failures={capture_fail}')
    print(f'  correction movement:          {len(corrections) - len(correction_fail)}/{len(corrections)} failures={correction_fail}')
    print(f'  control byte identity:        {len(controls) - len(control_identity_fail)}/{len(controls)} failures={control_identity_fail}')
    print(f'  before-render replay pins:    {len(before_rows) - len(before_replay_fail)}/{len(before_rows)} failures={before_replay_fail}')
    print(f'  after-render record pins:     {len(after_rows) - len(after_record_fail)}/{len(after_rows)} failures={after_record_fail}')
    print(f'  before-copy snapshot-116:     {len(RESTORE_MAP) - len(chain_fail)}/{len(RESTORE_MAP)} failures={chain_fail}')

    if (source_fail or byte_fail or capture_fail or correction_fail
            or control_identity_fail or before_replay_fail or after_record_fail
            or chain_fail):
        sys.exit(1)


if __name__ == '__main__':
    main()
