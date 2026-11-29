#!/usr/bin/env python3
"""Verify the REFCORR76 heading-wrapper collapsible ownership pins."""
import hashlib
import json
import re
import subprocess
import sys
from pathlib import Path

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]
PRIMARY = '1008-heading-collapsible-list-follower'


def load_jsonl(path):
    return [json.loads(line) for line in path.read_text(encoding='utf-8').splitlines() if line.strip()]


def run_batch(mode, cases):
    payload = ''.join(json.dumps({'id': c['id'], 'source': c['source']}, ensure_ascii=False) + '\n'
                      for c in cases)
    proc = subprocess.run(['php', str(ROOT / 'harness' / 'batch.php'), mode],
                          input=payload, text=True, capture_output=True, cwd=ROOT, timeout=300)
    if proc.returncode:
        sys.stderr.write(proc.stderr)
        sys.exit(proc.returncode)
    got = {}
    for line in proc.stdout.splitlines():
        if line.strip():
            row = json.loads(line)
            got[row['id']] = row.get('output', row.get('error', ''))
    return got


def normalize_li_span_question(render):
    return re.sub(r'<li><span>([^<>]*)</span></li>', r'<li>\1</li>', render)


def collapsible_content(render):
    match = re.search(
        r'<div class="collapsible-block-content">\n(.*?)\n</div>',
        render, flags=re.S)
    return '' if not match else match.group(1)


def token_rows(raw):
    return list(json.loads(raw).values())


def main():
    cases = load_jsonl(HERE / 'cases.jsonl')
    expected = json.loads((HERE / 'expected.json').read_text(encoding='utf-8'))
    captures = json.loads((HERE / 'captures.json').read_text(encoding='utf-8'))
    renders = {cid: value.rstrip('\n') for cid, value in run_batch('render', cases).items()}
    tokens = run_batch('tokens', cases)

    byte_fail = []
    for cid, want in expected.items():
        if normalize_li_span_question(renders.get(cid, '')) != want:
            byte_fail.append(cid)

    capture_fail = []
    for cid, cap in captures.items():
        if hashlib.sha256(cap['source'].encode()).hexdigest() != cap['source_sha256']:
            capture_fail.append(cid + ':source-sha')
        if not (cap['valid'] and cap['saved_source_matches']):
            capture_fail.append(cid + ':validity')
        if 'no raw outerHTML' not in cap['evidence_type']:
            capture_fail.append(cid + ':evidence-type')
        if 'unobserved' not in cap['unobserved_caveat'] or 'not pinned' not in cap['unobserved_caveat']:
            capture_fail.append(cid + ':li-span-caveat')

    shape_fail = []
    primary = renders.get(PRIMARY, '')
    content = collapsible_content(primary)
    if 'x' not in content:
        shape_fail.append('1008:x-not-inside-collapsible-content')
    outside_before_list = primary[:primary.find('<ul>') if '<ul>' in primary else len(primary)]
    if '<p><span>x</span></p>' in outside_before_list:
        shape_fail.append('1008:x-sibling-paragraph-remains')
    if not ('</div>\n<ul>' in primary or '</div>\r\n<ul>' in primary):
        shape_fail.append('1008:list-not-after-collapsible')
    if not re.search(r'<ul>\s*<li>(?:<span>)?i(?:</span>)?</li>\s*</ul>', primary):
        shape_fail.append('1008:list-item-i-missing')

    plain_content = collapsible_content(renders.get('control-plain-follower', ''))
    if 'x' in plain_content or '<p><span>x</span></p>' not in renders.get('control-plain-follower', ''):
        shape_fail.append('control-plain-follower:established-outside-ownership-lost')
    multi_content = collapsible_content(renders.get('control-multiline-heading', ''))
    if '<h1 id="toc0">line1</h1>' not in multi_content:
        shape_fail.append('control-multiline-heading:established-inside-ownership-lost')

    mechanism_fail = []
    primary_tokens = token_rows(tokens[PRIMARY])
    plain_tokens = token_rows(tokens['control-plain-follower'])
    primary_heading_ends = [tok[1] for tok in primary_tokens
                            if tok[0] == 'Heading' and tok[1].get('type') == 'end']
    if len(primary_heading_ends) != 1 or not primary_heading_ends[0].get('collapsible_crossing'):
        mechanism_fail.append('1008:heading-end-not-marked-crossing')
    if any(tok[0] == 'Paragraph' for tok in primary_tokens):
        mechanism_fail.append('1008:paragraph-token-wraps-owned-body')
    plain_heading_ends = [tok[1] for tok in plain_tokens
                          if tok[0] == 'Heading' and tok[1].get('type') == 'end']
    if len(plain_heading_ends) != 1 or plain_heading_ends[0].get('collapsible_crossing'):
        mechanism_fail.append('control-plain-follower:crossing-leak')
    if sum(1 for tok in plain_tokens if tok[0] == 'Paragraph' and tok[1].get('type') == 'start') != 2:
        mechanism_fail.append('control-plain-follower:paragraph-control-lost')

    print('REFCORR76 findings: 1 heading-wrapper collapsible ownership correction + 2 controls')
    print('  normalized exact render pins:       %d/%d failures=%s' % (len(expected) - len(byte_fail), len(expected), byte_fail))
    print('  frozen evidence/source SHA:         %d/%d failures=%s' % (len(captures) - len(capture_fail), len(captures), capture_fail))
    print('  live-observed ownership fidelity:   %s failures=%s' % ('pass' if not shape_fail else 'fail', shape_fail))
    print('  heading-end ownership mechanism:    %s failures=%s' % ('pass' if not mechanism_fail else 'fail', mechanism_fail))
    print('  li span wrapper: unobserved; verifier normalizes that question and does not pin it')
    if byte_fail or capture_fail or shape_fail or mechanism_fail:
        sys.exit(1)


if __name__ == '__main__':
    main()
