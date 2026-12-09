#!/usr/bin/env python3
"""Verify the REFCORR77 footnote/standalone math pins against the current checkout."""
import hashlib
import json
import re
import subprocess
import sys
from pathlib import Path

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]
sys.path.insert(0, '/home/roku/.local/state/wikijump/muse-bhl/post-agy-finish/lanes/ref-census-cn')
import census_compare_cn as cc


def run_batch(mode, cases):
    payload = ''.join(json.dumps({'id': c['id'], 'source': c['source']}, ensure_ascii=False) + '\n' for c in cases)
    proc = subprocess.run(['php', str(ROOT / 'harness' / 'batch.php'), mode], input=payload,
                          text=True, capture_output=True, cwd=ROOT, timeout=300)
    if proc.returncode:
        sys.stderr.write(proc.stderr)
        sys.exit(proc.returncode)
    rows = {}
    for line in proc.stdout.splitlines():
        if line.strip():
            row = json.loads(line)
            rows[row['id']] = row.get('output', row.get('error', ''))
    return rows


def canon_ref(raw):
    rc, tidy = cc.rc.run_tidy(raw)
    cc.rc.cleanup_tidy_tmp()
    return cc.canonical_census(tidy)


def main():
    cases = [json.loads(line) for line in (HERE / 'cases.jsonl').read_text(encoding='utf-8').splitlines() if line.strip()]
    expected = json.loads((HERE / 'expected.json').read_text(encoding='utf-8'))
    sys.path.insert(0, str((ROOT) / 'conformance'))
    from stage2_purify import purify_stage2_map
    expected = purify_stage2_map(ROOT, expected)
    captures = json.loads((HERE / 'captures.json').read_text(encoding='utf-8'))
    renders = {k: v.rstrip('\n') for k, v in run_batch('render', cases).items()}
    tokens = {k: json.loads(v) for k, v in run_batch('tokens', cases).items()}

    source_fail = [c['id'] for c in cases
                   if hashlib.sha256(c['source'].encode()).hexdigest() != c['source_sha256']]
    byte_fail = [cid for cid, want in expected.items() if renders.get(cid) != want]

    evidence_fail = []
    for cid in ('finding-1126', 'finding-1131', 'footnote-ownline-control'):
        cap = captures[cid]
        case = next(c for c in cases if c['id'] == cid)
        if cap['evidence_kind'] != 'element-inspection-description' or cap['source'] != case['source'] \
                or cap['source_sha256'] != case['source_sha256']:
            evidence_fail.append(cid)
    for cid in ('live-basic-envelope', 'live-empty-envelope'):
        cap = captures[cid]
        case = next(c for c in cases if c['id'] == cid)
        if not (cap.get('valid') and cap.get('stable') and cap.get('saved_source_matches')) \
                or cap['source'] != case['source']:
            evidence_fail.append(cid)

    shape_fail = []
    r1126 = renders.get('finding-1126', '')
    if 'The equation has not been processed correctly' in r1126 \
            or r1126.count('\\begin{equation} y \\end{equation}') != 1 \
            or not re.search(r'\(1\)[\s\S]{0,160}\\begin\{equation\} y \\end\{equation\}', r1126) \
            or '[[math]]i<br />\n[[/math]]' not in r1126 \
            or '\\begin{equation} i \\end{equation}' in r1126:
        shape_fail.append('finding-1126')

    r1131 = renders.get('finding-1131', '')
    if 'The equation has not been processed correctly' in r1131 \
            or r1131.count('\\begin{equation} \\end{equation}') != 1 \
            or not re.search(r'\(1\)[\s\S]{0,160}\\begin\{equation\} \\end\{equation\}', r1131) \
            or '[[footnote lab]]' not in r1131 \
            or re.search(r'<a[^>]*>lab</a>', r1131) \
            or '. [[math]]</div>' not in r1131:
        shape_fail.append('finding-1131')

    ro = renders.get('footnote-ownline-control', '')
    if '\\begin{equation} x+1 \\end{equation}' not in ro or '[[math]]x+1' in ro:
        shape_fail.append('footnote-ownline-control')

    token_fail = []
    wanted = {
        'finding-1126': ['y'],
        'finding-1131': [''],
        'footnote-ownline-control': ['x+1'],
    }
    for cid, bodies in wanted.items():
        math_tokens = [tok[1] for tok in tokens.get(cid, {}).values() if tok[0] == 'Math']
        if [tok.get('content') for tok in math_tokens] != bodies:
            token_fail.append(cid)

    canonical_fail = []
    for cid in ('live-basic-envelope', 'live-empty-envelope'):
        if canon_ref(renders[cid]) != cc.canonical_census(captures[cid]['html']):
            canonical_fail.append(cid)

    mechanism_fail = []
    rm = renders.get('render-mechanism-control', '')
    for fragment in (
        '\\begin{align} f_\\oplus \\propto P \\end{align}',
        '\\begin{equation} x = 1 y = 2 \\end{equation}',
        '\\begin{gather} A &amp; B &quot;quoted&quot; \'single\' &lt;tag&gt; \\end{gather}',
    ):
        if fragment not in rm:
            mechanism_fail.append(fragment)

    print('REFCORR77 pins: %d cases checked' % len(cases))
    print('  source hash pins:             %d/%d  failures=%s' % (len(cases) - len(source_fail), len(cases), source_fail))
    print('  expected-render byte pins:    %d/%d  failures=%s' % (len(expected) - len(byte_fail), len(expected), byte_fail))
    print('  frozen evidence pins:         %d/%d  failures=%s' % (5 - len(evidence_fail), 5, evidence_fail))
    print('  live shape oracles:           %d/%d  failures=%s' % (3 - len(shape_fail), 3, shape_fail))
    print('  token allocation pins:        %d/%d  failures=%s' % (3 - len(token_fail), 3, token_fail))
    print('  one-purify canonical fidelity:%d/%d  failures=%s' % (2 - len(canonical_fail), 2, canonical_fail))
    print('  render mechanism control:     %s  failures=%s' % ('pass' if not mechanism_fail else 'fail', mechanism_fail))
    print('  note: live shape oracles deliberately use equation/error, numbering, envelope text, and literal footnote text, not the unobserved span/div class attributes')
    if source_fail or byte_fail or evidence_fail or shape_fail or token_fail or canonical_fail or mechanism_fail:
        sys.exit(1)


if __name__ == '__main__':
    main()
