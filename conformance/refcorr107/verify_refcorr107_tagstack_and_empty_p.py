#!/usr/bin/env python3
"""Verify REFCORR107: Stage2Purifier Variant B1 (single-pass tag-stack & nesting
detector) plus S02 (rejected [[embed]] empty <p></p>) and S03b (empty inline
{{}} empty <p></p>) live-parity fixes.

Grounded in cached offline live Wikidot captures (zero live HTTP requests):
  - B1: button/probes4-captures::sb07 (wrapping <p> around <div class="error-block">
    stripped by Stage 2 libtidy repair).
  - S02: embed/captures::p17, embed/probes2-captures::se02, se04, se06
    (rejected javascript:/vbscript: [[embed]] renders "" instead of <p></p>).
  - S03b: inline3/tt/captures::tt17 (empty {{}}, {{ }}, {{0}} render "" instead
    of <p></p>, while @@@@ retains its REFCORR49 boundary).
"""
import json
import subprocess
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]

RENDER_CASES = [
    # Variant B1: block-in-<p> / structural nesting triggers Stage 2
    (
        'b1_button_invalid_single',
        '[[button LOCK]]',
        '<div class="error-block"><em>lock</em> is not a valid button type</div>',
    ),
    (
        'b1_button_invalid_pair',
        '[[button lock]]\n[[button sitetools]]',
        (
            '<div class="error-block"><em>lock</em> is not a valid button type</div>\n'
            '<br />\n'
            '<div class="error-block"><em>sitetools</em> is not a valid button type</div>'
        ),
    ),
    (
        'b1_span_para_crossing',
        '[[span]]a\n\nb[[/span]]',
        '<p><span>a</span></p>\n<p><span>b</span></p>',
    ),
    (
        'b1_inline_crossing',
        '**a //b** c//',
        '<p><strong>a <em>b</em></strong> <em>c</em></p>',
    ),
    # S02: rejected [[embed]] empty <p></p> -> ""
    (
        's02_embed_js_multiline',
        '[[embed]]\n<iframe src="JAVASCRIPT:alert(1)"></iframe>\n[[/embed]]',
        '',
    ),
    (
        's02_embed_js_inline',
        '[[embed]]<iframe src="javascript:alert(1)"></iframe>[[/embed]]',
        '',
    ),
    (
        's02_embed_vbscript',
        '[[embed]]<iframe src="vbscript:msgbox"></iframe>[[/embed]]',
        '',
    ),
    (
        's02_embed_hex_entity',
        '[[embed]]<iframe src="&#x6a;avascript:alert(1)"></iframe>[[/embed]]',
        '',
    ),
    (
        's02_embed_valid_control',
        '[[embed]]<iframe src="https://example.com"></iframe>[[/embed]]',
        '<p><iframe src="https://example.com"></iframe></p>',
    ),
    # S03b: empty inline {{}} empty <p></p> -> ""
    (
        's03b_tt_empty',
        '{{}}',
        '',
    ),
    (
        's03b_tt_space',
        '{{ }}',
        '',
    ),
    (
        's03b_tt_zero',
        '{{0}}',
        '',
    ),
    (
        's03b_tt_in_attributed_div',
        '[[div class="x"]]\n{{}}\n[[/div]]',
        '<div class="x"></div>',
    ),
    (
        's03b_tt_between_paras',
        'before\n\n{{}}\n\nafter',
        '<p>before</p>\n\n<p>after</p>',
    ),
    (
        's03b_tt_inline_control',
        'a{{}}b',
        '<p>ab</p>',
    ),
    (
        's03b_tt_padded_zero_control',
        '{{ 0 }}',
        '<p><tt>0</tt></p>',
    ),
    (
        's03b_raw_empty_control',
        '@@@@',
        '<p></p>',
    ),
]

DETECTOR_CASES = [
    ('well_formed_simple', '<p>hello <strong>world</strong><br />ok</p>', False),
    ('well_formed_nested_list', '<ul><li>a<ul><li>b</li></ul></li></ul>', False),
    ('skip_script_and_style_and_comment',
     '<!-- <p><div> --><div><script>var x = "<p><div>";</script><style>/* </span> */</style><p>ok</p></div>',
     False),
    ('stray_closer', '<p>ok</p></div>', True),
    ('crossed_closer', '<p><strong>x</p></strong>', True),
    ('stray_void_closer', '<p>a</br>b</p>', True),
    ('unclosed_at_eof', '<p>hello', True),
    ('block_in_inline', '<p><span><div>x</div></span></p>', True),
    ('block_in_p', '<p><div class="error-block">x</div></p>', True),
    ('hr_in_p', '<p><hr /></p>', True),
    ('block_in_dt', '<dl><dt><ul><li>x</li></ul></dt></dl>', True),
    ('hr_in_dt', '<dl><dt><hr /></dt></dl>', True),
    ('nested_a_in_a', '<p><a href="#1"><a href="#2">x</a></a></p>', True),
    ('direct_li_in_li', '<ul><li><li>x</li></li></ul>', True),
]


def check_detector() -> list[tuple[str, bool, bool]]:
    php_code = (
        'require "text-wiki/Text/Wiki/Internal/Stage2Purifier.php";'
        '$cases = json_decode(stream_get_contents(STDIN), true);'
        '$out = [];'
        'foreach ($cases as $c) {'
        '  $out[$c["id"]] = Text_Wiki_Internal_Stage2Purifier::outputHasHtmlStructuralAnomaly($c["html"]);'
        '}'
        'echo json_encode($out);'
    )
    payload = json.dumps([{'id': cid, 'html': html} for cid, html, _ in DETECTOR_CASES])
    proc = subprocess.run(
        ['php', '-r', php_code],
        input=payload,
        text=True,
        capture_output=True,
        cwd=ROOT,
        timeout=30,
    )
    if proc.returncode != 0:
        sys.stderr.write(proc.stderr)
        sys.exit(proc.returncode)
    got = json.loads(proc.stdout)
    failures = []
    for cid, _, want in DETECTOR_CASES:
        actual = bool(got.get(cid))
        if actual != want:
            failures.append((cid, want, actual))
    return failures


def main() -> int:
    det_failures = check_detector()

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

    render_failures = []
    for cid, _, want in RENDER_CASES:
        actual = got.get(cid, '')
        if actual != want:
            render_failures.append((cid, want, actual))

    print(
        f'REFCORR107 pins: detector {len(DETECTOR_CASES) - len(det_failures)}/{len(DETECTOR_CASES)}, '
        f'render {len(RENDER_CASES) - len(render_failures)}/{len(RENDER_CASES)}'
    )
    for cid, want, actual in det_failures:
        print(f'  FAIL detector {cid}: want={want!r} got={actual!r}')
    for cid, want, actual in render_failures:
        print(f'  FAIL render {cid}:')
        print(f'    want: {want!r}')
        print(f'    got:  {actual!r}')
    return 1 if (det_failures or render_failures) else 0


if __name__ == '__main__':
    sys.exit(main())
