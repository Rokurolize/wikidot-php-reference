#!/usr/bin/env python3
"""Verify port of 54fa9c031c94 (#2184 explicit-list two-run terminator and #2190 Image link boundary).

Grounded in already-frozen saved-page captures (zero live Wikidot calls):
  - #2184 two-run root capture:
    /home/roku/.local/state/wikijump/muse-bhl/max-ftml-break-bq-list/ftml-c-root-two-captures.json
    page ftml-c-root-explicit-20261208a-plainul-two-paragraph-root (page_id=1470232710, rev_id=1548868322)
    live HTML SHA-256: 1b2fc2d3492bc8752ea65fe53dfb5c06e928b6d684d18a0e5a662fdc21daa0b8
  - #2190 Image link leading-whitespace boundary:
    frozen saved page ftml-batch-verify-20261207-195012-0907a430 (rev_id=1548868923)
    measures U+0020 and NBSP acceptance; snapshot-109 rejection of CR/LF/VT/FF/TAB at index 0 is restored.
"""
import hashlib
import json
import subprocess
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]

FROZEN_TWO_RUN_CAPTURE = Path(
    '/home/roku/.local/state/wikijump/muse-bhl/max-ftml-break-bq-list/ftml-c-root-two-captures.json'
)
FROZEN_TWO_RUN_HTML_SHA256 = '1b2fc2d3492bc8752ea65fe53dfb5c06e928b6d684d18a0e5a662fdc21daa0b8'

CASES = [
    # #2184 explicit-list two-run terminator + controls
    (
        '2184-two-run-root',
        '[[ul]]\nfirst\n\nsecond\n[[/ul]]',
        '<ul>\n<li style="list-style: none">firstsecond</li>\n</ul>\n<br />',
    ),
    (
        '2184-two-run-ol',
        '[[ol]]\nfirst\n\nsecond\n[[/ol]]',
        '<ol>\n<li style="list-style: none">firstsecond</li>\n</ol>\n<br />',
    ),
    (
        '2184-three-run-root',
        '[[ul]]\nt1\n\nt2\n\nt3\n[[/ul]]',
        '<ul>\n<li style="list-style: none">t1\n<p>t2</p>\nt3</li>\n</ul>\n<br />',
    ),
    (
        '2184-single-run',
        '[[ul]]\nonly\n[[/ul]]',
        '<ul>\n<li style="list-style: none">only</li>\n</ul>\n<br />',
    ),
    # #2190 Image link leading-whitespace boundary + controls
    (
        '2190-image-cr',
        '[[image a.jpg link="\rx"]]',
        '<p>[[image a.jpg link=&quot;<br />\nx&quot;]]</p>',
    ),
    (
        '2190-image-lf',
        '[[image a.jpg link="\nx"]]',
        '<p>[[image a.jpg link=&quot;<br />\nx&quot;]]</p>',
    ),
    # REFCORR339 (oc-probe2b-20261214-12): live Wikidot accepts leading
    # discarded C0 whitespace (\x0B VT / \x0C FF) in non-external link=
    # values and strips it via stripDiscardedC0 / PHP trim() semantics.
    (
        '2190-image-vt',
        '[[image a.jpg link="\x0bx"]]',
        '<a href="/x"><img src="/local--files//a.jpg" alt="a.jpg" class="image" /></a>',
    ),
    (
        '2190-image-ff',
        '[[image a.jpg link="\fx"]]',
        '<a href="/x"><img src="/local--files//a.jpg" alt="a.jpg" class="image" /></a>',
    ),
    (
        '2190-image-space',
        '[[image a.jpg link=" x"]]',
        '<a href="/%20x"><img src="/local--files//a.jpg" alt="a.jpg" class="image" /></a>',
    ),
    # REFCORR126 (#201): live Wikidot collapses [ \t]+ runs in image link=""
    # to a single %20 (verified on sandbox-for-codex w39-s4-10/19/20).
    (
        '2190-image-tab',
        '[[image a.jpg link="\tx"]]',
        '<a href="/%20x"><img src="/local--files//a.jpg" alt="a.jpg" class="image" /></a>',
    ),
    (
        '2190-image-nbsp',
        '[[image a.jpg link="\u00a0x"]]',
        '<a href="/%C2%A0x"><img src="/local--files//a.jpg" alt="a.jpg" class="image" /></a>',
    ),
    (
        '2190-image-ext-space',
        '[[image a.jpg link=" https://example.com/x"]]',
        '<p>[[image a.jpg link=&quot; <a href="https://example.com/x">https://example.com/x</a>&quot;]]</p>',
    ),
]


def run_batch(mode):
    payload = ''.join(
        json.dumps({'id': cid, 'source': src}, ensure_ascii=False) + '\n'
        for cid, src, _ in CASES
    )
    proc = subprocess.run(
        ['php', str(ROOT / 'harness' / 'batch.php'), mode],
        input=payload,
        text=True,
        capture_output=True,
        cwd=ROOT,
        timeout=180,
    )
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
    rendered = {cid: val.rstrip('\n') for cid, val in run_batch('render').items()}
    tokens = run_batch('tokens')

    failures = []
    for cid, _, want in CASES:
        got = rendered.get(cid)
        if got != want:
            failures.append(f'{cid}: got={got!r} want={want!r}')

    # Verify frozen root capture hash if present on host
    if FROZEN_TWO_RUN_CAPTURE.is_file():
        cap = json.loads(FROZEN_TWO_RUN_CAPTURE.read_text(encoding='utf-8'))
        live_html = cap['plainul-two-paragraph-root']['html']
        if hashlib.sha256(live_html.encode('utf-8')).hexdigest() != FROZEN_TWO_RUN_HTML_SHA256:
            failures.append('frozen-two-run-capture:sha256-mismatch')
        if rendered.get('2184-two-run-root') != live_html:
            failures.append('2184-two-run-root:live-html-mismatch')

    # Token mechanism pins
    def list_tokens(cid):
        toks = json.loads(tokens[cid])
        return [v[1] for v in toks.values() if isinstance(v, list) and v[0] == 'List']

    two_ends = [t for t in list_tokens('2184-two-run-root') if t.get('type') == 'explicit_list_end']
    if not two_ends or two_ends[0].get('trail') != '\n':
        failures.append(f'2184-two-run-trail={two_ends}')

    one_ends = [t for t in list_tokens('2184-single-run') if t.get('type') == 'explicit_list_end']
    if not one_ends or one_ends[0].get('trail') != '':
        failures.append(f'2184-single-run-trail={one_ends}')

    def image_tokens(cid):
        toks = json.loads(tokens[cid])
        return [v[1] for v in toks.values() if isinstance(v, list) and v[0] == 'Image']

    space_toks = image_tokens('2190-image-space')
    if not space_toks or space_toks[0].get('attr', {}).get('link') != ' x':
        failures.append(f'2190-space-token={space_toks}')
    for cid in ('2190-image-cr', '2190-image-lf'):
        if image_tokens(cid):
            failures.append(f'{cid}:unexpected-image-token')

    print(f'REFCORR102 port-54fa9c03 pins: {len(CASES) - len(failures)}/{len(CASES)} passed; failures={failures}')
    if failures:
        sys.exit(1)


if __name__ == '__main__':
    main()
