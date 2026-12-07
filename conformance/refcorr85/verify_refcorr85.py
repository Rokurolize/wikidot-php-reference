#!/usr/bin/env python3
"""Verify the REFCORR85 pins against the current checkout.

Run from anywhere:  python3 conformance/refcorr85/verify_refcorr85.py

The four live-backed cases encode the fragments captured on
`ftml-batch-verify-20261207-085913-a1a102d6` revision 0 in
`oc-live-audit-s8-20261207` (one saved sandbox page). Checks:

  1. every case's batch render equals the retained exact expected render
     (byte regression pin);
  2. a1/a2 tidy-agree with the live fragment byte-for-byte;
  3. a3's module handoff wire is the documented serving-layer seam: after
     masking the reference's `þmodule ...þ` handoff and live's executed
     list-pages box, the two tidy fragments agree, and the token stream
     carries the two claimed openers with their exact names and bodies;
  4. a4 differs from live only in the opaque per-store token: the page
     segment and SHA-1 digest are exact, the token is a digit-only stand-in,
     and the whole fragment matches live after token masking.

Controls are reference-behavior pins only; no live agreement is claimed for
them. Tidy is the same libtidy binding the audit used
(`libtidy_wikidot.so`, override with WIKIDOT_TIDY_SO).
"""
import ctypes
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


def canon_module_seam(s):
    # The executed module output is a serving-layer surface, so the seam
    # comparison masks it and then uses the repository's canonical whitespace
    # rule (collapse runs between tags). The reference's masked remainder is
    # otherwise byte-identical to live's.
    return re.sub(r'>\s+<', '><', canon_module_seam_raw(s).strip())


def canon_module_seam_raw(s):
    return LIST_PAGES_BOX.sub('', MODULE_WIRE.sub('', s))


def mask_stored_token(s):
    return re.sub(r'(/html/[0-9a-f]{40}-)\d+', r'\1TOKEN', s)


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
    cases = [json.loads(l) for l in (HERE / 'cases.jsonl').read_text(encoding='utf-8').splitlines()
             if l.strip()]
    expected = json.loads((HERE / 'expected.json').read_text(encoding='utf-8'))
    captures = json.loads((HERE / 'captures.json').read_text(encoding='utf-8'))
    by_id = {c['id']: c for c in cases}

    rendered = run_batch('render', cases)
    got = {cid: value.rstrip('\n') for cid, value in rendered.items()}

    failures = []
    for cid, want in expected.items():
        if got.get(cid) != want:
            failures.append(('expected-render', cid, repr(want), repr(got.get(cid))))

    live = captures['live']
    for cid in ('a1-hash-led-triple', 'a2-double-open'):
        ref = tidy(got.get(cid, ''))
        want = tidy(live[cid]['html'])
        if ref != want:
            failures.append(('live-tidy', cid, repr(want), repr(ref)))

    # a3: the openers are claimed; only the module-execution surface differs.
    ref3 = tidy(got.get('a3-module-separators', ''))
    live3 = tidy(live['a3-module-separators']['html'])
    if canon_module_seam(ref3) != canon_module_seam(live3):
        failures.append(('live-tidy-module-seam', 'a3-module-separators',
                         repr(canon_module_seam(live3)), repr(canon_module_seam(ref3))))
    for literal in ('[[module  CSS]]', '[[module\tListPages]]', 'body { color: red; }'):
        if literal in got.get('a3-module-separators', ''):
            failures.append(('a3-literal-residue', 'a3-module-separators', literal, ''))

    tokens = run_batch('tokens', [by_id['a3-module-separators']])
    module_tokens = []
    for tid, token in json.loads(tokens['a3-module-separators']).items():
        if token[0] == 'Module':
            module_tokens.append(token[1])
    want_modules = [
        {'moduleName': 'CSS', 'attr': '', 'module_body': 'body { color: red; }'},
        {'moduleName': 'ListPages', 'attr': '', 'module_body': 'body'},
    ]
    if module_tokens != want_modules:
        failures.append(('a3-module-tokens', 'a3-module-separators',
                         repr(want_modules), repr(module_tokens)))

    # a4: exact page segment and digest; only the opaque token is a stand-in.
    ref4 = got.get('a4-stored-html', '')
    live4 = live['a4-stored-html']['html']
    page = captures['capture']['page']
    m_ref = HTML_SRC.search(ref4)
    m_live = HTML_SRC.search(live4)
    if not m_ref or not m_live:
        failures.append(('a4-iframe-src-shape', 'a4-stored-html', 'stored-html src', repr(ref4)))
    else:
        if m_ref.group('sha') != m_live.group('sha'):
            failures.append(('a4-digest', 'a4-stored-html',
                             m_live.group('sha'), m_ref.group('sha')))
        if not m_ref.group('src').startswith('/' + page + '/html/'):
            failures.append(('a4-page-segment', 'a4-stored-html',
                             '/' + page + '/html/', m_ref.group('src')))
        if m_ref.group('token').startswith('0'):
            failures.append(('a4-token-shape', 'a4-stored-html', 'no leading zero',
                             m_ref.group('token')))
        if mask_stored_token(ref4) != mask_stored_token(live4):
            failures.append(('a4-live-token-mask', 'a4-stored-html',
                             repr(mask_stored_token(live4)), repr(mask_stored_token(ref4))))

    if failures:
        for kind, cid, want, actual in failures:
            print('FAIL', kind, cid)
            print('  want:', want)
            print('  got :', actual)
        sys.exit(1)

    print('REFCORR85 pins: %d cases (%d live-backed + %d controls)'
          % (len(expected), len(live), len(expected) - len(live)))
    print('  expected-render byte pins:    %d/%d' % (len(expected), len(expected)))
    print('  live tidy agreement (a1/a2):  2/2')
    print('  live module seam (a3):        pass; module tokens 2/2')
    print('  live stored-html URL (a4):    pass; page segment + SHA-1 exact, token masked')


if __name__ == '__main__':
    main()
