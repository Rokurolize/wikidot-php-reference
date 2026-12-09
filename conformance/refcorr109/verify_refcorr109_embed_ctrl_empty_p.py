#!/usr/bin/env python3
"""Verify REFCORR109 (Lane AM2): live-parity fixes for [[embed]] iframe
attributes/list-closing, empty-bold <p></p>, Form Feed attribute separator,
C0 control-byte stripping in raw spans, and ESC/DEL percent-encoding in URL
hrefs.

Grounded in cached offline live Wikidot captures from
/tmp/ak-wave/master-live-verify-results.json (zero live HTTP requests):
  - ak-019: **[!-- c --]** -> "" (not <p></p>)
  - ak-026: [[embed]] <iframe src="http://e.com" playsinline> -> playsinline=""
  - ak-027: [[embed]] <iframe src="http://e.com/a<b"> -> error-block
  - ak-037: [[span \x0cclass="a"]]x[[/span]] -> <p><span>x</span></p>
  - ak-064: SKIPPED (batch_clean <div> wrapper artifact; standalone live
    purifyHtml truncates at <!--wrapdelimiter--> as pinned by refcorr85
    and refcorr106).
  - ak-077: [[div \x0cclass="a"]]\nx\n[[/div]] -> drops class="a"
  - ak-078: @@a\x1fb@@ -> strips \x1f (US) inside raw span
  - ak-079: @<a\x1fb>@ -> strips \x1f (US) inside angle-raw span
  - ak-080: http://example.com/a\x1bb -> %1B in href, raw \x1b in label
  - ak-081: http://example.com/a\x7fb -> %7F in href, raw \x7f in label
  - ak-084: @@a\x0bb@@ -> strips \x0b (VT) inside raw span
"""
import json
import subprocess
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]

RENDER_CASES = [
    # ak-019: empty bold after comment removal drops empty <p></p>
    (
        'ak-019_bold_comment_empty_p',
        '**[!-- c --]**',
        '',
    ),
    (
        'ak-019_ctrl_bare_empty_bold',
        '****',
        '',
    ),
    (
        'ak-019_ctrl_bold_with_text',
        '**a[!-- c --]b**',
        '<p><strong>ab</strong></p>',
    ),
    (
        'ak-019_ctrl_empty_raw_preserved',
        '@@@@',
        '<p></p>',
    ),
    # ak-026: valueless playsinline on <iframe> renders playsinline=""
    (
        'ak-026_embed_iframe_playsinline',
        '[[embed]]\n<iframe src="http://e.com" playsinline></iframe>\n[[/embed]]',
        '<p><iframe src="http://e.com" playsinline=""></iframe></p>',
    ),
    (
        'ak-026_ctrl_embed_iframe_allowfullscreen',
        '[[embed]]\n<iframe src="http://e.com" allowfullscreen></iframe>\n[[/embed]]',
        '<p><iframe src="http://e.com" allowfullscreen="allowfullscreen"></iframe></p>',
    ),
    (
        'ak-026_ctrl_embed_iframe_playsinline_explicit',
        '[[embed]]\n<iframe src="http://e.com" playsinline="playsinline"></iframe>\n[[/embed]]',
        '<p><iframe src="http://e.com" playsinline="playsinline"></iframe></p>',
    ),
    # ak-027: '<' (and '>') inside quoted <iframe> attribute rejected
    (
        'ak-027_embed_iframe_lt_in_src',
        '[[embed]]\n<iframe src="http://e.com/a<b"></iframe>\n[[/embed]]',
        '<div class="error-block">Sorry, no match for the embedded content.</div>',
    ),
    (
        'ak-027_ctrl_embed_iframe_gt_in_src',
        '[[embed]]\n<iframe src="http://e.com/a>b"></iframe>\n[[/embed]]',
        '<div class="error-block">Sorry, no match for the embedded content.</div>',
    ),
    (
        'ak-027_ctrl_embed_iframe_valid',
        '[[embed]]\n<iframe src="http://e.com/a"></iframe>\n[[/embed]]',
        '<p><iframe src="http://e.com/a"></iframe></p>',
    ),
    # ak-037 & ak-077: Form Feed (\x0c) is not an attribute separator
    (
        'ak-037_span_ff_attr_dropped',
        '[[span \x0cclass="a"]]x[[/span]]',
        '<p><span>x</span></p>',
    ),
    (
        'ak-037_ctrl_span_normal_attr',
        '[[span class="a"]]x[[/span]]',
        '<p><span class="a">x</span></p>',
    ),
    (
        'ak-077_div_ff_attr_dropped',
        '[[div \x0cclass="a"]]\nx\n[[/div]]',
        '<div><p>x</p>\n\n</div>',
    ),
    (
        'ak-077_ctrl_div_normal_attr',
        '[[div class="a"]]\nx\n[[/div]]',
        '<div class="a"><p>x</p>\n\n</div>',
    ),
    # ak-078, ak-079, ak-084: discarded C0 controls stripped inside raw spans
    (
        'ak-078_raw_at_us_stripped',
        '@@a\x1fb@@',
        '<p><span style="white-space: pre-wrap;">ab</span></p>',
    ),
    (
        'ak-079_raw_angle_us_stripped',
        '@<a\x1fb>@',
        '<p><span style="white-space: pre-wrap;">ab</span></p>',
    ),
    (
        'ak-084_raw_at_vt_stripped',
        '@@a\x0bb@@',
        '<p><span style="white-space: pre-wrap;">ab</span></p>',
    ),
    (
        'ak-078_ctrl_raw_nul_to_space',
        '@@a\x00b@@',
        '<p><span style="white-space: pre-wrap;">a b</span></p>',
    ),
    (
        'ak-078_ctrl_raw_esc_kept',
        '@@a\x1bb@@',
        '<p><span style="white-space: pre-wrap;">a\x1bb</span></p>',
    ),
    (
        'ak-078_ctrl_raw_del_kept',
        '@@a\x7fb@@',
        '<p><span style="white-space: pre-wrap;">a\x7fb</span></p>',
    ),
    # ak-080 & ak-081: ESC/DEL percent-encoded in href, raw in link text
    (
        'ak-080_url_esc_href_encoded',
        'http://example.com/a\x1bb',
        '<p><a href="http://example.com/a%1Bb">http://example.com/a\x1bb</a></p>',
    ),
    (
        'ak-081_url_del_href_encoded',
        'http://example.com/a\x7fb',
        '<p><a href="http://example.com/a%7Fb">http://example.com/a\x7fb</a></p>',
    ),
    (
        'ak-080_ctrl_url_plain',
        'http://example.com/ab',
        '<p><a href="http://example.com/ab">http://example.com/ab</a></p>',
    ),
    (
        'ak-080_ctrl_url_described_esc',
        '[http://example.com/a\x1bb label]',
        '<p><a href="http://example.com/a%1Bb">label</a></p>',
    ),
]


def main() -> int:
    payload = ''.join(
        json.dumps({'id': cid, 'source': src}, ensure_ascii=False) + '\n'
        for cid, src, _ in RENDER_CASES
    )
    proc = subprocess.run(
        ['php', str(ROOT / 'harness' / 'batch.php'), 'render'],
        input=payload,
        text=True,
        capture_output=True,
        cwd=ROOT,
        timeout=120,
    )
    if proc.returncode != 0:
        sys.stderr.write(proc.stderr)
        return proc.returncode

    got = {}
    for line in proc.stdout.splitlines():
        if line.strip():
            row = json.loads(line)
            got[row['id']] = row.get('output', '').rstrip('\n')

    failures = []
    for cid, _, want in RENDER_CASES:
        actual = got.get(cid, '')
        if actual != want:
            failures.append((cid, want, actual))

    print(
        f'REFCORR109 pins: render {len(RENDER_CASES) - len(failures)}/{len(RENDER_CASES)}'
    )
    for cid, want, actual in failures:
        print(f'  FAIL render {cid}:')
        print(f'    want: {want!r}')
        print(f'    got:  {actual!r}')
    return 1 if failures else 0


if __name__ == '__main__':
    sys.exit(main())
