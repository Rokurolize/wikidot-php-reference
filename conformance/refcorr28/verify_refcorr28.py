#!/usr/bin/env python3
"""Verify the REFCORR28 image/span/embed regression pins against the local checkout."""
import json, subprocess, sys, os
ROOT=os.path.abspath(os.path.join(os.path.dirname(__file__),'../..'))
BASE=os.path.dirname(__file__)
cases=[]
for line in open(os.path.join(BASE,'refcorr28-cases.jsonl'),encoding='utf8'):
    cases.append(json.loads(line))
payload=''.join(json.dumps(c,ensure_ascii=False,separators=(',',':'))+'\n' for c in cases)
p=subprocess.run(['php','harness/batch.php','render'],input=payload,text=True,capture_output=True,cwd=ROOT)
if p.returncode:
    sys.stderr.write(p.stderr); sys.exit(p.returncode)
expected=json.load(open(os.path.join(BASE,'refcorr28-expected.json'),encoding='utf8'))
# REFCORR107 (S02) addendum: live Wikidot captures (embed/captures::p17,
# probes2::se02/se04/se06) confirm rejected javascript:/vbscript: [[embed]]
# renders "" rather than Stage 1 <p></p>. Keep refcorr28-expected.json
# untouched as frozen provenance.
SUPERSEDED_REFCORR107 = {
    'r28-embed-src-js-control': '',
}
failed=[]
seen=set()
for line in p.stdout.splitlines():
    row=json.loads(line); cid=row['id']; seen.add(cid)
    got=row.get('output','').rstrip('\n')
    want=SUPERSEDED_REFCORR107.get(cid, expected[cid]['html'])
    if got!=want:
        failed.append((cid,want,got))
missing=set(expected)-seen
if missing or failed:
    for cid in sorted(missing): print('MISSING',cid)
    for cid,want,got in failed:
        print('FAIL',cid); print('want:',repr(want)); print('got :',repr(got))
    sys.exit(1)
print('REFCORR28 pins: %d/%d exact'%(len(expected),len(expected)))
