#!/usr/bin/env python3
"""Verify the REFCORR85 pins against the current checkout.

Run from anywhere:  python3 conformance/refcorr85/verify_refcorr85.py

The four live-backed cases encode the fragments captured on
`ftml-batch-verify-20261207-085913-a1a102d6` revision 0 in
`oc-live-audit-s8-20261207` (one saved sandbox page). Checks:

  1. source SHA-256 pins, role inventory, expected-render byte pins, capture
     provenance/hash pins, predecessor file and snapshot-107 tag chain, and
     before/after render replay records;
  2. a1/a2 tidy-agree with the live fragment byte-for-byte;
  3. a3's module handoff wire is the documented serving-layer seam: after
     masking the reference's `þmodule ...þ` handoff and live's executed
     list-pages box, the two tidy fragments agree, and the token stream
     carries the two claimed openers with their exact names and bodies;
  4. a4 differs from live only in the opaque per-store token: the page
     segment and SHA-1 digest are exact, the token is a digit-only stand-in,
     and the whole fragment matches live after token masking.

Movement scope: `correction` and `variation` cases must move from the
snapshot-107 predecessors, `control` cases must be byte-identical. Controls
are reference-behavior pins only; no live agreement is claimed for them. Tidy
is the same libtidy binding the audit used (`libtidy_wikidot.so`, override
with WIKIDOT_TIDY_SO).
"""
import ctypes
import hashlib
import json
import os
import re
import subprocess
import sys
from pathlib import Path

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]
TIDY_SO = os.environ.get(
    'WIKIDOT_TIDY_SO',
    '/home/roku/.local/state/wikijump/muse-bhl/neon-php-diff-sweep-20261206/work/libtidy_wikidot.so')
BASE_TAG = 'snapshot-107'
PREDECESSORS = {
    'text-wiki/Text/Wiki/Parse/Default/Freelink.php': 'Freelink.php.before-refcorr85',
    'text-wiki/Text/Wiki/Parse/Default/Tableadv.php': 'Tableadv.php.before-refcorr85',
    'text-wiki/Text/Wiki/Parse/Default/Module.php': 'Module.php.before-refcorr85',
    'text-wiki/Text/Wiki/Parse/Default/Html.php': 'Html.parse.php.before-refcorr85',
    'text-wiki/Text/Wiki/Render/Xhtml/Html.php': 'Html.render.php.before-refcorr85',
    'harness/batch.php': 'batch.php.before-refcorr85',
}

_lib = ctypes.CDLL(TIDY_SO)
_lib.tidy_wikidot_fragment.argtypes = [ctypes.c_char_p, ctypes.c_size_t,
                                       ctypes.POINTER(ctypes.c_size_t)]
_lib.tidy_wikidot_fragment.restype = ctypes.c_void_p
_lib.tidy_wikidot_free.argtypes = [ctypes.c_void_p]
_lib.tidy_wikidot_free.restype = None


def tidy(html):
    if not html:
        return ''
    raw = html.encode('utf-8', errors='replace')
    n = ctypes.c_size_t(0)
    ptr = _lib.tidy_wikidot_fragment(raw, len(raw), ctypes.byref(n))
    if not ptr:
        return html
    try:
        return ctypes.string_at(ptr, n.value).decode('utf-8', errors='replace')
    finally:
        _lib.tidy_wikidot_free(ptr)


MODULE_WIRE = re.compile(r'þmodule\s+"[^"]*"[^þ]*þ', re.I)
LIST_PAGES_BOX = re.compile(r'<div class="list-pages-box">.*?</div>\s*</div>', re.S)
HTML_SRC = re.compile(
    r'(<iframe\b[^>]*\bsrc="(?P<src>/[^"]*/html/(?P<sha>[0-9a-f]{40})-(?P<token>\d+))"[^>]*>.*?</iframe>)',
    re.S)


def canon_module_seam_raw(s):
    return LIST_PAGES_BOX.sub('', MODULE_WIRE.sub('', s))


def canon_module_seam(s):
    # The executed module output is a serving-layer surface, so the seam
    # comparison masks it and then uses the repository's canonical whitespace
    # rule (collapse runs between tags). The reference's masked remainder is
    # otherwise byte-identical to live's.
    return re.sub(r'>\s+<', '><', canon_module_seam_raw(s).strip())


def mask_stored_token(s):
    return re.sub(r'(/html/[0-9a-f]{40}-)\d+', r'\1TOKEN', s)


def sha256_text(s):
    return hashlib.sha256(s.encode('utf-8')).hexdigest()


def read_jsonl(path):
    return [json.loads(l) for l in Path(path).read_text(encoding='utf-8').splitlines() if l.strip()]


def run_batch(mode, cases):
    payload = ''.join(json.dumps(c, ensure_ascii=False) + '\n' for c in cases)
    proc = subprocess.run(['php', str(ROOT / 'harness' / 'batch.php'), mode],
                          input=payload, text=True, capture_output=True,
                          cwd=ROOT, timeout=300)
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
    cases = read_jsonl(HERE / 'cases.jsonl')
    expected = json.loads((HERE / 'expected.json').read_text(encoding='utf-8'))
    captures = json.loads((HERE / 'captures.json').read_text(encoding='utf-8'))
    before = {row['id']: row['output'] for row in read_jsonl(HERE / 'before-render.jsonl')}
    after = {row['id']: row['output'] for row in read_jsonl(HERE / 'after-render.jsonl')}
    by_id = {c['id']: c for c in cases}

    failures = []

    def fail(kind, cid, want, actual):
        failures.append((kind, cid, repr(want), repr(actual)))

    # Source pins, role inventory, capture provenance.
    roles = {}
    for case in cases:
        if sha256_text(case['source']) != case['sha256']:
            fail('source-sha256', case['id'], case['sha256'], sha256_text(case['source']))
        roles.setdefault(case['role'], []).append(case['id'])
    if (len(roles.get('correction', [])) != 4 or len(roles.get('variation', [])) != 2
            or len(roles.get('control', [])) != 5):
        fail('role-inventory', '-', '4 correction + 2 variation + 5 control',
             {k: len(v) for k, v in roles.items()})

    cap = captures['capture']
    for key in ('source_sha256', 'page_content_sha256', 'revision_no', 'revision_id',
                'saved_source_matches', 'page_stable', 'artifacts'):
        if key not in cap:
            fail('capture-provenance', '-', key, 'missing')
    if cap.get('saved_source_matches') is not True or cap.get('page_stable') is not True:
        fail('capture-provenance', '-', 'matching and stable', cap.get(key))
    for cid, item in captures['live'].items():
        if sha256_text(item['html']) != item['html_sha256']:
            fail('capture-html-sha256', cid, item['html_sha256'], sha256_text(item['html']))
        if sha256_text(item['tidy']) != item['tidy_sha256']:
            fail('capture-tidy-sha256', cid, item['tidy_sha256'], sha256_text(item['tidy']))

    # Predecessor copies and the snapshot tag chain.
    tag = subprocess.run(['git', 'rev-parse', '-q', '--verify', BASE_TAG + '^{commit}'],
                         cwd=ROOT, text=True, capture_output=True)
    if tag.returncode:
        fail('tag-chain', '-', BASE_TAG, 'missing')
    for path, copy_name in PREDECESSORS.items():
        copy_path = HERE / copy_name
        if not copy_path.exists():
            fail('predecessor-copy', path, copy_name, 'missing')
            continue
        copy_bytes = copy_path.read_text(encoding='utf-8')
        tagged = subprocess.run(['git', 'show', BASE_TAG + ':' + path],
                                cwd=ROOT, text=True, capture_output=True)
        if tagged.returncode or tagged.stdout != copy_bytes:
            fail('predecessor-copy', path, BASE_TAG + ':' + path, copy_name)
        current = (ROOT / path).read_text(encoding='utf-8')
        if current == copy_bytes:
            fail('predecessor-copy', path, 'current differs from predecessor', 'unchanged')

    # Renders and exact pins.
    rendered = run_batch('render', cases)
    got = {cid: value.rstrip('\n') for cid, value in rendered.items()}
    for cid, want in expected.items():
        if got.get(cid) != want:
            fail('expected-render', cid, want, got.get(cid))
    if after != expected:
        fail('after-render-record', '-', 'matches expected.json', 'differs')
    for cid in expected:
        if got.get(cid) != after.get(cid):
            fail('after-render-replay', cid, after.get(cid), got.get(cid))

    # Movement scope: corrections/variations move, controls stay identical.
    for case in cases:
        cid = case['id']
        moved = before.get(cid) != after.get(cid)
        if case['role'] in ('correction', 'variation') and not moved:
            fail('movement', cid, 'moved', 'unchanged')
        if case['role'] == 'control' and moved:
            fail('control-identity', cid, before.get(cid), after.get(cid))

    live = captures['live']
    for cid in ('a1-hash-led-triple', 'a2-double-open'):
        ref = tidy(got.get(cid, ''))
        want = tidy(live[cid]['html'])
        if ref != want:
            fail('live-tidy', cid, want, ref)

    # a3: the openers are claimed; only the module-execution surface differs.
    ref3 = tidy(got.get('a3-module-separators', ''))
    live3 = tidy(live['a3-module-separators']['html'])
    if canon_module_seam(ref3) != canon_module_seam(live3):
        fail('live-tidy-module-seam', 'a3-module-separators',
             canon_module_seam(live3), canon_module_seam(ref3))
    for literal in ('[[module  CSS]]', '[[module\tListPages]]', 'body { color: red; }'):
        if literal in got.get('a3-module-separators', ''):
            fail('a3-literal-residue', 'a3-module-separators', literal, '')

    tokens = run_batch('tokens', [by_id['a3-module-separators']])
    module_tokens = []
    for token in json.loads(tokens['a3-module-separators']).values():
        if token[0] == 'Module':
            module_tokens.append(token[1])
    want_modules = [
        {'moduleName': 'CSS', 'attr': '', 'module_body': 'body { color: red; }'},
        {'moduleName': 'ListPages', 'attr': '', 'module_body': 'body'},
    ]
    if module_tokens != want_modules:
        fail('a3-module-tokens', 'a3-module-separators', want_modules, module_tokens)

    # a4: exact page segment and digest; only the opaque token is a stand-in.
    ref4 = got.get('a4-stored-html', '')
    live4 = live['a4-stored-html']['html']
    page = captures['capture']['page']
    m_ref = HTML_SRC.search(ref4)
    m_live = HTML_SRC.search(live4)
    if not m_ref or not m_live:
        fail('a4-iframe-src-shape', 'a4-stored-html', 'stored-html src', ref4)
    else:
        if m_ref.group('sha') != m_live.group('sha'):
            fail('a4-digest', 'a4-stored-html', m_live.group('sha'), m_ref.group('sha'))
        if not m_ref.group('src').startswith('/' + page + '/html/'):
            fail('a4-page-segment', 'a4-stored-html', '/' + page + '/html/', m_ref.group('src'))
        if m_ref.group('token').startswith('0'):
            fail('a4-token-shape', 'a4-stored-html', 'no leading zero', m_ref.group('token'))
        if mask_stored_token(ref4) != mask_stored_token(live4):
            fail('a4-live-token-mask', 'a4-stored-html',
                 mask_stored_token(live4), mask_stored_token(ref4))

    if failures:
        for kind, cid, want, actual in failures:
            print('FAIL', kind, cid)
            print('  want:', want)
            print('  got :', actual)
        sys.exit(1)

    print('REFCORR85 pins: %d cases (%d correction + %d variation + %d control)'
          % (len(expected), len(roles['correction']), len(roles['variation']), len(roles['control'])))
    print('  source SHA-256 pins:          %d/%d' % (len(cases), len(cases)))
    print('  capture provenance/hashes:    %d/%d live fragments' % (len(live), len(live)))
    print('  predecessor + tag chain:      %d/%d at %s' % (len(PREDECESSORS), len(PREDECESSORS), BASE_TAG))
    print('  expected-render byte pins:    %d/%d' % (len(expected), len(expected)))
    print('  before/after replay records:  %d/%d' % (len(after), len(after)))
    print('  movement scope:               pass (4 correction + 2 variation moved; 5 controls identical)')
    print('  live tidy agreement (a1/a2):  2/2')
    print('  live module seam (a3):        pass; module tokens 2/2')
    print('  live stored-html URL (a4):    pass; page segment + SHA-1 exact, token masked')


if __name__ == '__main__':
    main()
