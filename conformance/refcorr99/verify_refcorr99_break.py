#!/usr/bin/env python3
"""Verify REFCORR99 Break.php + Tighten.php P0 regression fix.

Covers the 13 live-backed cases regressed by REFCORR97's `/ +_\\n/` regex
(12 i2225_* list cases + c2230_bold_twospace_break) alongside the REFCORR97
u1-p09a/b multi-space break controls and single-space break control.
Zero live Wikidot calls; all live HTML expectations are frozen from Y10's
snapshot-121 audit (revs 1548873794 and 1548873805) and REFCORR97.
"""
import json
import re
import subprocess
import sys
from pathlib import Path

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]

CASES = [
    # 13 restored live-backed cases (regressed in s120/REFCORR97, passed in s119)
    {
        'id': 'c2230_bold_twospace_break',
        'role': 'correction',
        'page': 'ftml-f7-color-inline-20261208-041120-53b179cf',
        'revision_id': 1548873794,
        'source': '**  _\n**',
        'live_html': '<p>**<br />\n**</p>',
        'expected': '<p>**<br />\n**</p>',
    },
    {
        'id': 'i2225_ul_2sp',
        'role': 'correction',
        'page': 'ftml-gem-f6-native-list-20261208-041257-48f53f7e',
        'revision_id': 1548873805,
        'source': '*  _',
        'live_html': '<ul><li><br /></li></ul>',
        'expected': '<ul>\n<li><br />\n</li>\n</ul>',
    },
    {
        'id': 'i2225_ol_2sp',
        'role': 'correction',
        'page': 'ftml-gem-f6-native-list-20261208-041257-48f53f7e',
        'revision_id': 1548873805,
        'source': '#  _',
        'live_html': '<ol><li><br /></li></ol>',
        'expected': '<ol>\n<li><br />\n</li>\n</ol>',
    },
    {
        'id': 'i2225_ul_3sp',
        'role': 'correction',
        'page': 'ftml-gem-f6-native-list-20261208-041257-48f53f7e',
        'revision_id': 1548873805,
        'source': '*   _',
        'live_html': '<ul><li><br /></li></ul>',
        'expected': '<ul>\n<li><br />\n</li>\n</ul>',
    },
    {
        'id': 'i2225_ul_2sp_next_text',
        'role': 'correction',
        'page': 'ftml-gem-f6-native-list-20261208-041257-48f53f7e',
        'revision_id': 1548873805,
        'source': '*  _\nb',
        'live_html': '<ul><li><br />\nb</li></ul>',
        'expected': '<ul>\n<li><br />\nb</li>\n</ul>',
    },
    {
        'id': 'i2225_ol_2sp_next_text',
        'role': 'correction',
        'page': 'ftml-gem-f6-native-list-20261208-041257-48f53f7e',
        'revision_id': 1548873805,
        'source': '#  _\nb',
        'live_html': '<ol><li><br />\nb</li></ol>',
        'expected': '<ol>\n<li><br />\nb</li>\n</ol>',
    },
    {
        'id': 'i2225_ul_2sp_next_item',
        'role': 'correction',
        'page': 'ftml-gem-f6-native-list-20261208-041257-48f53f7e',
        'revision_id': 1548873805,
        'source': '*  _\n* b',
        'live_html': '<ul><li><br />\n* b</li></ul>',
        'expected': '<ul>\n<li><br />\n* b</li>\n</ul>',
    },
    {
        'id': 'i2225_ul_item_then_2sp',
        'role': 'correction',
        'page': 'ftml-gem-f6-native-list-20261208-041257-48f53f7e',
        'revision_id': 1548873805,
        'source': '* a\n*  _',
        'live_html': '<ul><li>a</li><li><br /></li></ul>',
        'expected': '<ul>\n<li>a</li>\n<li><br />\n</li>\n</ul>',
    },
    {
        'id': 'i2225_ul_2sp_blank_b',
        'role': 'correction',
        'page': 'ftml-gem-f6-native-list-20261208-041257-48f53f7e',
        'revision_id': 1548873805,
        'source': '*  _\n\nb',
        'live_html': '<ul><li><br /></li></ul><p>b</p>',
        'expected': '<ul>\n<li><br />\n</li>\n</ul><p>b</p>',
    },
    {
        'id': 'i2225_ol_2sp_blank_b',
        'role': 'correction',
        'page': 'ftml-gem-f6-native-list-20261208-041257-48f53f7e',
        'revision_id': 1548873805,
        'source': '#  _\n\nb',
        'live_html': '<ol><li><br /></li></ol><p>b</p>',
        'expected': '<ol>\n<li><br />\n</li>\n</ol><p>b</p>',
    },
    {
        'id': 'i2225_bq_ul_2sp',
        'role': 'correction',
        'page': 'ftml-gem-f6-native-list-20261208-041257-48f53f7e',
        'revision_id': 1548873805,
        'source': '> *  _',
        'live_html': '<blockquote><ul><li><br /></li></ul></blockquote>',
        'expected': '<blockquote><ul>\n<li><br />\n</li>\n</ul></blockquote>',
    },
    {
        'id': 'i2225_ul_nested_2sp',
        'role': 'correction',
        'page': 'ftml-gem-f6-native-list-20261208-041257-48f53f7e',
        'revision_id': 1548873805,
        'source': '* a\n *  _',
        'live_html': '<ul><li>a\n<ul><li><br /></li></ul></li></ul>',
        'expected': '<ul>\n<li>a\n<ul>\n<li><br />\n</li>\n</ul>\n</li>\n</ul>',
    },
    {
        'id': 'i2225_ul_tab_underscore',
        'role': 'correction',
        'page': 'ftml-gem-f6-native-list-20261208-041257-48f53f7e',
        'revision_id': 1548873805,
        'source': '*\t_',
        'live_html': '<ul><li><br /></li></ul>',
        'expected': '<ul>\n<li><br />\n</li>\n</ul>',
    },
    # REFCORR97 u1-p09a/b + single-space nonregression controls
    {
        'id': 'u1-p09a-two-spaces-underscore',
        'role': 'control',
        'page': 'refcorr97',
        'revision_id': None,
        'source': 'a  _\nb',
        'live_html': '<p>a<br />\nb</p>',
        'expected': '<p>a<br />\nb</p>',
    },
    {
        'id': 'u1-p09b-three-spaces-underscore',
        'role': 'control',
        'page': 'refcorr97',
        'revision_id': None,
        'source': 'a   _\nb',
        'live_html': '<p>a<br />\nb</p>',
        'expected': '<p>a<br />\nb</p>',
    },
    {
        'id': 'ctrl-single-space-underscore',
        'role': 'control',
        'page': 'refcorr97',
        'revision_id': None,
        'source': 'a _\nb',
        'live_html': '<p>a<br />\nb</p>',
        'expected': '<p>a<br />\nb</p>',
    },
]


def norm_html(s):
    s = s.replace('\xa0', ' ').replace('&#160;', ' ')
    s = re.sub(r'>\s+<', '><', s.strip())
    s = re.sub(r'\s+', ' ', s)
    return s


def run_batch(mode, cases):
    payload = ''.join(
        json.dumps({'id': c['id'], 'source': c['source']}, ensure_ascii=False) + '\n'
        for c in cases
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
    got_raw = run_batch('render', CASES)
    got = {cid: value.rstrip('\n') for cid, value in got_raw.items()}

    byte_fail = [c['id'] for c in CASES if got.get(c['id']) != c['expected']]
    live_fail = [c['id'] for c in CASES if norm_html(got.get(c['id'], '')) != norm_html(c['live_html'])]

    # Mechanism pin: Break.php keeps single-space regex and sets trim_preceding_space.
    tokens_raw = run_batch('tokens', [CASES[0], CASES[1], CASES[13]])
    mech_fail = []
    for cid in ('c2230_bold_twospace_break', 'i2225_ul_2sp', 'u1-p09a-two-spaces-underscore'):
        toks = json.loads(tokens_raw[cid])
        tok_vals = toks.values() if isinstance(toks, dict) else toks
        break_toks = [t for t in tok_vals if isinstance(t, list) and t and t[0] == 'Break']
        if not break_toks or not break_toks[0][1].get('trim_preceding_space'):
            mech_fail.append(cid)

    corrections = [c for c in CASES if c['role'] == 'correction']
    controls = [c for c in CASES if c['role'] == 'control']
    print(f'REFCORR99 Break P0 fix: {len(corrections)} restored live cases + {len(controls)} u1-p09 controls')
    print(f'  expected-render byte pins: {len(CASES) - len(byte_fail)}/{len(CASES)} failures={byte_fail}')
    print(f'  frozen live-HTML parity:   {len(CASES) - len(live_fail)}/{len(CASES)} failures={live_fail}')
    print(f'  Break token mechanism pin: {3 - len(mech_fail)}/3 failures={mech_fail}')

    if byte_fail or live_fail or mech_fail:
        sys.exit(1)


if __name__ == '__main__':
    main()
