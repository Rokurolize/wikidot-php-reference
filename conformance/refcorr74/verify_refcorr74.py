#!/usr/bin/env python3
"""Verify REFCORR74's six empty-anchor/bold/bracket/href pins."""
import hashlib
import json
import re
import subprocess
import sys
from pathlib import Path

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]
CENSUS = Path('/home/roku/.local/state/wikijump/muse-bhl/post-agy-finish/lanes/ref-census-cn')
sys.path.insert(0, str(CENSUS))
import census_compare_cn as cc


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
            got[row['id']] = row.get('output', row.get('error', '')).rstrip('\n')
    return got


def purify_once(html):
    rc, tidy = cc.rc.run_tidy(html)
    cc.rc.cleanup_tidy_tmp()
    if rc != 0:
        raise RuntimeError('tidy failed')
    return tidy, cc.canonical_census(tidy)


def attrs_of(tag):
    return dict((m.group(1), m.group(2) or '') for m in re.finditer(r'([^\s=/>]+)(?:="([^"]*)")?', tag))


def main():
    cases = [json.loads(l) for l in (HERE / 'cases.jsonl').read_text(encoding='utf-8').splitlines() if l.strip()]
    expected = json.loads((HERE / 'expected.json').read_text(encoding='utf-8'))
    captures = json.loads((HERE / 'captures.json').read_text(encoding='utf-8'))
    overrides = json.loads((ROOT / 'conformance' / 'superseded_overrides.json').read_text(encoding='utf-8'))
    expected.update({cid: entry['expected_html'] for cid, entry in overrides['refcorr74'].items()})
    got = run_batch(cases)

    byte_fail = [cid for cid, want in expected.items() if got.get(cid) != want]
    source_fail = []
    for c in cases:
        cap = captures[c['id']]
        if cap['source'] != c['source'] or hashlib.sha256(cap['source'].encode()).hexdigest() != cap['source_sha256']:
            source_fail.append(c['id'])

    tidy_fail = []
    semantic_fail = []
    canonical = {}
    for c in cases:
        cid = c['id']
        try:
            _tidy, canon = purify_once(got[cid])
            canonical[cid] = canon
        except Exception:
            tidy_fail.append(cid)
            continue

    def links(canon):
        return re.findall(r'<a\s+([^>]*)>(.*?)</a>', canon)

    def check(cid, ok, label):
        if not ok and cid not in semantic_fail:
            semantic_fail.append(cid + ':' + label)

    if '971' in canonical:
        ls = links(canonical['971'])
        check('971', len(ls) == 2 and all('href' in attrs_of(a) and attrs_of(a)['href'] in ('', None) for a, _b in ls), 'two-empty-href-anchors')
        check('971', all(re.sub(r'<[^>]+>', '', body) == '' for _a, body in ls), 'empty-anchor-bodies')
        check('971', '[[/a]]' not in canonical['971'], 'surplus-close-consumed')
    if '1043' in canonical:
        ls = links(canonical['1043'])
        check('1043', len(ls) == 3 and all('href' in attrs_of(a) and re.sub(r'<[^>]+>', '', body) == '' for a, body in ls), 'three-empty-anchors')
        check('1043', '[[a]]' not in canonical['1043'] and '[[/a]]' not in canonical['1043'], 'no-literal-anchor-residue')
    if '1084' in canonical:
        ls = links(canonical['1084'])
        check('1084', len(ls) == 1 and ls[0][1] == 'z' and 'href' in attrs_of(ls[0][0]), 'link-text-z')
        check('1084', '<strong' not in canonical['1084'], 'no-bold-wrapper')
    if '1030' in canonical:
        check('1030', '<strong>' in canonical['1030'] and '</strong>' in canonical['1030'], 'bold-forms')
        inner = re.search(r'<strong>(.*?)</strong>', canonical['1030'])
        check('1030', bool(inner and re.search(r'<a\s+[^>]*href[^>]*></a>', inner.group(1)) and inner.group(1).endswith('y')), 'empty-anchor-inside-bold-and-y')
    if '1044' in canonical:
        check('1044', canonical['1044'] == '<p>x</p>', 'plain-x-no-element')
    if '1136' in canonical:
        ls = links(canonical['1136'])
        check('1136', len(ls) == 1 and attrs_of(ls[0][0]).get('href') == 'http://x%20label' and ls[0][1] == 'http://x label', 'space-percent-encoded-href')

    print('REFCORR74 pins: 6 frozen element-inspection findings checked')
    print('  exact corrected render byte pins: %d/%d failures=%s' % (len(expected) - len(byte_fail), len(expected), byte_fail))
    print('  frozen capture source hashes:     %d/%d failures=%s' % (len(cases) - len(source_fail), len(cases), source_fail))
    print('  one-purify canonicalization:      %d/%d failures=%s' % (len(cases) - len(tidy_fail), len(cases), tidy_fail))
    print('  live-shape semantic fidelity:     %d/%d failures=%s' % (len(cases) - len(set(x.split(':')[0] for x in semantic_fail)), len(cases), semantic_fail))
    if byte_fail or source_fail or tidy_fail or semantic_fail:
        sys.exit(1)


if __name__ == '__main__':
    main()
