#!/usr/bin/env python3
import sys
"""Verify the REFCORR32 button, Size-edge whitespace, and terminal Break pins."""
import json, subprocess, sys, os
ROOT=os.path.abspath(os.path.join(os.path.dirname(__file__),'../..'))
BASE=os.path.dirname(__file__)
cases=[json.loads(line) for line in open(os.path.join(BASE,'refcorr32-cases.jsonl'),encoding='utf8')]
payload=''.join(json.dumps(c,ensure_ascii=False,separators=(',',':'))+'\n' for c in cases)
p=subprocess.run(['php','harness/batch.php','render'],input=payload,text=True,capture_output=True,cwd=ROOT)
if p.returncode:
    sys.stderr.write(p.stderr); sys.exit(p.returncode)
expected=json.load(open(os.path.join(BASE,'refcorr32-expected.json'),encoding='utf8'))
sys.path.insert(0, os.path.join(ROOT, 'conformance'))
from stage2_purify import purify_stage2_map
expected = purify_stage2_map(ROOT, expected)
failed=[]; seen=set()
# REFCORR85 addendum: r32-freelink-categorized-case was superseded by
# 1897-triple-slug-leading-slash-case (live preserves case on colon-bearing
# leading-slash targets). Keep refcorr32-expected.json untouched as provenance.
SUPERSEDED_REFCORR85 = {
    'r32-freelink-categorized-case': '<p><a href="/decomm:723-D-1-testing-log">x</a></p>',
}
# REFCORR107 (Variant B1) addendum: live Wikidot (button/probes4-captures::sb07)
# confirms the wrapping <p> around <div class="error-block"> is stripped by
# Stage 2 purifyHtml. Keep refcorr32-expected.json untouched as provenance.
SUPERSEDED_REFCORR107 = {
    'r32-button-invalid-negative': (
        '<div class="error-block"><em>lock</em> is not a valid button type</div>\n'
        '<br />\n'
        '<div class="error-block"><em>sitetools</em> is not a valid button type</div>'
    ),
}
SUPERSEDED_CURRENT = {**SUPERSEDED_REFCORR85, **SUPERSEDED_REFCORR107}
for line in p.stdout.splitlines():
    row=json.loads(line); cid=row['id']; seen.add(cid)
    got=row.get('output','').rstrip('\n')
    want=SUPERSEDED_CURRENT.get(cid, expected[cid]['html'])
    if got!=want: failed.append((cid,want,got))
missing=set(expected)-seen
if missing or failed:
    for cid in sorted(missing): print('MISSING',cid)
    for cid,want,got in failed:
        print('FAIL',cid); print('want:',repr(want)); print('got :',repr(got))
    sys.exit(1)
print('REFCORR32 pins: %d/%d exact'%(len(expected),len(expected)))
