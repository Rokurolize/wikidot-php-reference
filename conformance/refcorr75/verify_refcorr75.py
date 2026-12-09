#!/usr/bin/env python3
"""Verify the REFCORR75 @@ empty-owner interaction pins."""
import hashlib
import html as htmlmod
import json
import re
import subprocess
import sys
from pathlib import Path

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]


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


def visible_text(render):
    text = re.sub(r'<br\s*/>', '\n', render)
    text = re.sub(r'<[^>]+>', '', text)
    return htmlmod.unescape(text)


def token_rows(raw):
    return list(json.loads(raw).values())


def main():
    cases = load_jsonl(HERE / 'cases.jsonl')
    expected = json.loads((HERE / 'expected.json').read_text(encoding='utf-8'))
    sys.path.insert(0, str((ROOT) / 'conformance'))
    from stage2_purify import purify_stage2_map
    expected = purify_stage2_map(ROOT, expected)
    captures = json.loads((HERE / 'captures.json').read_text(encoding='utf-8'))
    renders = {cid: value.rstrip('\n') for cid, value in run_batch('render', cases).items()}
    tokens = run_batch('tokens', cases)

    byte_fail = [cid for cid, want in expected.items() if renders.get(cid) != want]

    capture_fail = []
    for cid, cap in captures.items():
        if hashlib.sha256(cap['source'].encode()).hexdigest() != cap['source_sha256']:
            capture_fail.append(cid + ':source-sha')
        if cap['evidence_type'].find('no raw outerHTML') < 0:
            capture_fail.append(cid + ':evidence-type')
        if not cap['valid']:
            capture_fail.append(cid + ':valid')

    shape_fail = []
    strike = renders['1111-strike-two-lines']
    if not (strike.startswith('<p>') and strike.endswith('</p>') and strike.count('<p>') == 1):
        shape_fail.append('1111:one-paragraph')
    if strike.count('<span style="text-decoration: line-through;">') != 1:
        shape_fail.append('1111:strikeformed')
    if '<br />' not in strike:
        shape_fail.append('1111:line-break')
    lines = [line.strip() for line in visible_text(strike).splitlines() if line.strip()]
    if lines != ['@@', '@@']:
        shape_fail.append('1111:two-visible-at-lines')
    strike_inner = re.search(
        r'<span style="text-decoration: line-through;">(.*)</span>',
        strike, flags=re.S)
    inner_lines = [] if not strike_inner else [
        line.strip() for line in visible_text(strike_inner.group(1)).splitlines() if line.strip()]
    if inner_lines != ['@@', '@@']:
        shape_fail.append('1111:both-at-lines-inside-strike')
    if '&#8212;' in strike or '—' in strike:
        shape_fail.append('1111:em-dash-leak')

    link = renders['1104-labeled-link-refused']
    anchors = re.findall(r'<a\s+([^>]*)>(.*?)</a>', link, flags=re.S)
    if len(anchors) != 1:
        shape_fail.append('1104:anchor-count')
    else:
        attrs, text = anchors[0]
        href = re.search(r'href="([^"]*)"', attrs)
        if not href or href.group(1) != 'http://x/' or text != 'http://x/':
            shape_fail.append('1104:bare-url-anchor')
    if re.search(r'<a\s+[^>]*>x@@</a>', link):
        shape_fail.append('1104:labeled-link-formed')
    if visible_text(link).strip() != '[http://x/ x@@]':
        shape_fail.append('1104:literal-bracket-visible-text')

    mechanism_fail = []
    t1111 = token_rows(tokens['1111-strike-two-lines'])
    t1104 = token_rows(tokens['1104-labeled-link-refused'])
    if sum(1 for tok in t1111 if tok[0] == 'Raw' and tok[1].get('text') == '') != 2:
        mechanism_fail.append('1111:two-empty-raw-owners')
    if sum(1 for tok in t1104 if tok[0] == 'Raw' and tok[1].get('text') == '') != 1:
        mechanism_fail.append('1104:one-empty-raw-owner')
    if not any(tok[0] == 'Strikethrough' and tok[1].get('type') == 'start' for tok in t1111):
        mechanism_fail.append('1111:no-strike-start-token')
    if not any(tok[0] == 'Strikethrough' and tok[1].get('type') == 'end' for tok in t1111):
        mechanism_fail.append('1111:no-strike-end-token')
    url_types = [tok[1].get('type') for tok in t1104 if tok[0] == 'Url']
    if url_types != ['inline']:
        mechanism_fail.append('1104:url-not-single-inline')
    control_types = [tok[1].get('type') for tok in token_rows(tokens['control-labeled-link']) if tok[0] == 'Url']
    if control_types != ['descr']:
        mechanism_fail.append('control:ordinary-described-link-lost')

    print('REFCORR75 findings: 2 corrections through one @@ empty-owner mechanism + 5 controls')
    print('  exact corrected render pins:      %d/%d failures=%s' % (len(expected) - len(byte_fail), len(expected), byte_fail))
    print('  frozen evidence/source SHA:       %d/%d failures=%s' % (len(captures) - len(capture_fail), len(captures), capture_fail))
    print('  live-observed shape fidelity:     %s failures=%s' % ('pass' if not shape_fail else 'fail', shape_fail))
    print('  shared empty-owner token mechanism:%s failures=%s' % (' pass' if not mechanism_fail else 'fail', mechanism_fail))
    print('  attribution caveat: 1111 per-source assignment is inferred; the pin is the observed shape, both @@ lines inside one strike span')
    if byte_fail or capture_fail or shape_fail or mechanism_fail:
        sys.exit(1)


if __name__ == '__main__':
    main()
