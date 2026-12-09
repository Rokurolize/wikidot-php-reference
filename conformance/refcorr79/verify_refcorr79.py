#!/usr/bin/env python3
"""Verify the REFCORR79 visible-reading measurement closures.

REFCORR79 intentionally has no live raw-byte comparison: the authorized
pages.get_one API route returned XML-RPC fault 403 for sigma10-jp-test before any
page HTML was served. The four closures here are therefore pinned at the frozen
browser visible/element-reading level only, and the verifier also pins the
unadjudicated snapshot-95 reference renders for the five open empty-element
questions so they cannot accidentally be treated as settled.
"""
import hashlib
import json
import subprocess
import sys
from pathlib import Path

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]

CLOSURES = ('1085', '1024', '1027', '1028')
OPEN_EMPTY = ('974', '1153')
SETTLED_EMPTY = ('968', '970', '1041')
SETTLED_EXPECTED = {'968': '', '970': '', '1041': '<p>x</p>'}


def load_jsonl(path):
    return [json.loads(l) for l in path.read_text(encoding='utf-8').splitlines() if l.strip()]


def run_batch(cases):
    payload = ''.join(json.dumps({'id': c['id'], 'source': c['source']}, ensure_ascii=False) + '\n'
                      for c in cases)
    proc = subprocess.run(['php', str(ROOT / 'harness' / 'batch.php'), 'render'],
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


def main():
    cases = load_jsonl(HERE / 'cases.jsonl')
    expected = json.loads((HERE / 'expected.json').read_text(encoding='utf-8'))
    sys.path.insert(0, str((ROOT) / 'conformance'))
    from stage2_purify import purify_stage2_map
    expected_raw = expected
    expected = purify_stage2_map(ROOT, expected)
    captures = json.loads((HERE / 'captures.json').read_text(encoding='utf-8'))
    remainders = json.loads((HERE / 'open-remainders.json').read_text(encoding='utf-8'))
    api_failure = json.loads((HERE / 'api-failure.json').read_text(encoding='utf-8'))
    verdicts = load_jsonl(HERE / 'verdicts.jsonl')

    got = run_batch(cases)
    current_byte_ids = [cid for cid in expected if cid != '1024']
    byte_fail = [cid for cid in current_byte_ids if got.get(cid, '').rstrip('\n') != expected[cid]]

    source_fail = []
    for row in cases:
        cid = row['id']
        cap = captures[cid]
        digest = hashlib.sha256(row['source'].encode()).hexdigest()
        if digest != cap['source_sha256'] or row['source'] != cap['source']:
            source_fail.append(cid)

    capture_fail = []
    for cid in CLOSURES:
        cap = captures[cid]
        if not (cap['valid'] and cap['saved_source_matches']):
            capture_fail.append(cid + ':validity')
        if cap['raw_html_available'] is not False:
            capture_fail.append(cid + ':raw-html-flag')
        if cap['reference_exact_fragment'] != expected_raw[cid]:
            capture_fail.append(cid + ':fragment-pin')

    # The frozen rows are not raw HTML. These oracles check exactly what the
    # browser reading did observe, no more.
    oracle_fail = []
    c1085 = captures['1085']['browser_record']
    if c1085.get('href') != '' or c1085.get('visible') != 'y' or 'EMPTY link' not in c1085.get('live', ''):
        oracle_fail.append('1085')
    c1024 = captures['1024']['browser_record']
    if c1024.get('href') != '' or c1024.get('visible') != '** y' or 'literal asterisks' not in c1024.get('live', ''):
        oracle_fail.append('1024')
    c1027 = captures['1027']['browser_record']
    if c1027.get('href') != '' or c1027.get('visible') != '** y**' or 'not bold' not in c1027.get('live', ''):
        oracle_fail.append('1027')
    c1028 = captures['1028']['browser_record']
    if c1028.get('href') != 'http://foo' or c1028.get('visible') != 'xy' or 'empty anchor' not in c1028.get('live', ''):
        oracle_fail.append('1028')

    # Re-derive but do not adjudicate the five empty-element reference shapes.
    open_rows = remainders['empty_element_questions_api_unsettled']
    open_cases = [{'id': fid, 'source': open_rows[fid]['source']} for fid in OPEN_EMPTY]
    open_got = run_batch(open_cases)
    open_render_fail = []
    for fid in OPEN_EMPTY:
        want = open_rows[fid]['reference_snapshot95_render']
        if open_got.get(fid, '').rstrip('\n') != want:
            open_render_fail.append(fid)

    settled_rows = remainders.get('superseded_empty_element_questions', {})
    settled_cases = [{'id': fid, 'source': settled_rows[fid]['source']} for fid in SETTLED_EMPTY
                     if fid in settled_rows]
    settled_got = run_batch(settled_cases)
    settled_render_fail = [fid for fid in SETTLED_EMPTY
                           if settled_got.get(fid, '').rstrip('\n') != SETTLED_EXPECTED[fid]]

    remainder_fail = []
    if sorted(open_rows) != sorted(OPEN_EMPTY):
        remainder_fail.append('empty-element-set')
    if sorted(settled_rows) != sorted(SETTLED_EMPTY):
        remainder_fail.append('superseded-empty-element-set')
    for fid in SETTLED_EMPTY:
        if settled_rows.get(fid, {}).get('settled_by') != 'refcorr84':
            remainder_fail.append(fid + ':settled-by')
    additional = remainders.get('additional_named_open_remainders', {})
    for key in ('1008-li-span-wrapping', '1085-empty-strong-presence', '1024-space-inside-or-outside-anchor'):
        if key not in additional:
            remainder_fail.append(key)

    api_fail = []
    fault = api_failure.get('application_fault', {})
    if api_failure.get('no_page_html_read') is not True:
        api_fail.append('no_page_html_read')
    if api_failure.get('zero_pages_touched') is not True:
        api_fail.append('zero_pages_touched')
    if fault.get('xmlrpc_faultCode') != 403:
        api_fail.append('faultCode')
    if 'Access to this site through the API is forbidden' not in fault.get('xmlrpc_faultString', ''):
        api_fail.append('faultString')
    if api_failure.get('result') != 'API route failed before any page HTML was returned':
        api_fail.append('result')

    verdict_fail = []
    byid = {row['id']: row for row in verdicts}
    for cid in CLOSURES:
        if byid.get(cid, {}).get('verdict') != 'measurement-closure-visible-reading':
            verdict_fail.append(cid)
    for fid in OPEN_EMPTY:
        if byid.get(fid, {}).get('verdict') != 'open-api-unsettled':
            verdict_fail.append(fid)
    for fid in SETTLED_EMPTY:
        if byid.get(fid, {}).get('verdict') != 'settled-by-refcorr84':
            verdict_fail.append(fid)

    print('REFCORR79: 4 visible-reading closures; zero parser corrections; 2 empty-element questions open; 3 superseded')
    print('  closure exact reference pins:  %d/%d active failures=%s (1024 superseded by REFCORR-next)' % (len(current_byte_ids) - len(byte_fail), len(current_byte_ids), byte_fail))
    print('  capture/source hash pins:      %d/%d failures=%s' % (len(captures) - len(source_fail), len(captures), source_fail))
    print('  frozen capture validity pins:  %d/%d failures=%s' % (len(captures) - len(capture_fail), len(captures), capture_fail))
    print('  visible-reading oracles:       %s failures=%s' % ('pass' if not oracle_fail else 'fail', oracle_fail))
    print('  open-shape reference rederive: %d/%d failures=%s' % (len(OPEN_EMPTY) - len(open_render_fail), len(OPEN_EMPTY), open_render_fail))
    print('  superseded-shape settlement:   %d/%d failures=%s' % (len(SETTLED_EMPTY) - len(settled_render_fail), len(SETTLED_EMPTY), settled_render_fail))
    print('  named open remainders:         %s failures=%s' % ('pass' if not remainder_fail else 'fail', remainder_fail))
    print('  API-failure record:            %s failures=%s' % ('pass' if not api_fail else 'fail', api_fail))
    print('  verdicts:                      %s failures=%s' % ('pass' if not verdict_fail else 'fail', verdict_fail))
    if (byte_fail or source_fail or capture_fail or oracle_fail or open_render_fail
            or remainder_fail or api_fail or verdict_fail or settled_render_fail):
        sys.exit(1)


if __name__ == '__main__':
    main()
