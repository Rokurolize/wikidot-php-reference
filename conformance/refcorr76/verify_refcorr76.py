#!/usr/bin/env python3
"""Verify the amended REFCORR76 heading-collapsible ownership pins."""
import hashlib
import json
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


def collapsible_content(render):
    start = render.find('<div class="collapsible-block-content">')
    if start < 0:
        return None
    start += len('<div class="collapsible-block-content">\n')
    end = render.find('\n</div>', start)
    return None if end < 0 else render[start:end]


def token_rows(raw):
    return list(json.loads(raw).values())


def main():
    cases = load_jsonl(HERE / 'cases.jsonl')
    expected = json.loads((HERE / 'expected.json').read_text(encoding='utf-8'))
    captures = json.loads((HERE / 'captures.json').read_text(encoding='utf-8'))
    renders = {cid: value.rstrip('\n') for cid, value in run_batch('render', cases).items()}
    tokens = run_batch('tokens', cases)

    byte_fail = [cid for cid, want in expected.items() if renders.get(cid, '') != want]

    cap = captures[PRIMARY]
    capture_fail = []
    if hashlib.sha256(cap['source'].encode()).hexdigest() != cap['source_sha256']:
        capture_fail.append('source-sha')
    if not (cap['valid'] and cap['saved_source_matches']):
        capture_fail.append('validity')
    if 'no raw outerHTML' not in cap['original_evidence_type']:
        capture_fail.append('original-evidence-type')
    if 'unobserved' not in cap['original_unobserved_caveat'] or 'not pinned' not in cap['original_unobserved_caveat']:
        capture_fail.append('original-caveat-quote')
    if not cap['caveat_status'].startswith('retired:'):
        capture_fail.append('caveat-not-retired')
    if hashlib.sha256(cap['followup_live_fragment'].encode()).hexdigest() != cap['followup_live_fragment_sha256']:
        capture_fail.append('followup-fragment-self-sha')
    for key, pathkey in (
        ('followup_full_html_sha256', 'followup_html_path'),
        ('followup_page_source_sha256', 'followup_page_source_path'),
        ('followup_evidence_record_sha256', 'followup_evidence_record_path'),
        ('followup_captures_sha256', 'followup_captures_path'),
    ):
        path = Path(cap[pathkey])
        if not path.is_file() or hashlib.sha256(path.read_bytes()).hexdigest() != cap[key]:
            capture_fail.append(key)
    if cap['snapshot95_reference_sha256'] != cap['followup_live_fragment_sha256']:
        capture_fail.append('snapshot95-not-live-fragment-sha')

    shape_fail = []
    primary = renders.get(PRIMARY, '')
    if primary != cap['followup_live_fragment']:
        shape_fail.append('1008:not-exact-frozen-live-fragment')
    if '<li>i</li>' not in primary or '<li><span>i</span></li>' in primary:
        shape_fail.append('1008:list-item-not-bare')
    if '<p><span>x</span></p>' not in primary:
        shape_fail.append('1008:x-outside-paragraph-missing')
    if collapsible_content(primary) != '<h1 id="toc0"></h1>':
        shape_fail.append('1008:collapsible-content-not-empty-heading')
    if '<h1 id="toc0">x</h1>' in primary:
        shape_fail.append('1008:x-inside-content-heading')

    plain = renders.get('control-plain-follower', '')
    if '<p><span>x</span></p>' not in plain or '<p>next</p>' not in plain:
        shape_fail.append('control-plain-follower:outside-ownership-lost')
    multi_content = collapsible_content(renders.get('control-multiline-heading', ''))
    if multi_content is None or '<h1 id="toc0">line1</h1>' not in multi_content:
        shape_fail.append('control-multiline-heading:established-inside-ownership-lost')

    mechanism_fail = []
    primary_tokens = token_rows(tokens[PRIMARY])
    primary_heading_ends = [tok[1] for tok in primary_tokens
                            if tok[0] == 'Heading' and tok[1].get('type') == 'end']
    if len(primary_heading_ends) != 1 or primary_heading_ends[0].get('collapsible_crossing'):
        mechanism_fail.append('1008:heading-end-crossing-survives')
    if sum(1 for tok in primary_tokens if tok[0] == 'Paragraph' and tok[1].get('type') == 'start') != 1:
        mechanism_fail.append('1008:outside-body-paragraph-token-missing')
    multi_tokens = token_rows(tokens['control-multiline-heading'])
    multi_heading_ends = [tok[1] for tok in multi_tokens
                          if tok[0] == 'Heading' and tok[1].get('type') == 'end']
    if len(multi_heading_ends) != 1 or not multi_heading_ends[0].get('collapsible_crossing'):
        mechanism_fail.append('control-multiline-heading:established-crossing-lost')

    print('REFCORR76 amended pins: finding 1008 exact raw-live settlement + 2 controls')
    print('  exact render pins:                %d/%d failures=%s' % (len(expected) - len(byte_fail), len(expected), byte_fail))
    print('  frozen evidence/source SHA:       %s failures=%s' % ('pass' if not capture_fail else 'fail', capture_fail))
    print('  live-observed byte fidelity:      %s failures=%s' % ('pass' if not shape_fail else 'fail', shape_fail))
    print('  heading-end ownership mechanism:  %s failures=%s' % ('pass' if not mechanism_fail else 'fail', mechanism_fail))
    print('  li span caveat:                   retired; the exact bare-li bytes are pinned and no normalizer remains')
    if byte_fail or capture_fail or shape_fail or mechanism_fail:
        sys.exit(1)


if __name__ == '__main__':
    main()
