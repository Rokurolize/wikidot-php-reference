#!/usr/bin/env python3
"""Verify REFCORR78: fallback-footnoteblock lead-in structure.

The frozen live evidence for finding 1160 is element/text inspection from a
single browser readback, not raw outerHTML. This verifier therefore separates
two kinds of pins:

* structural live oracle: trailing footnote references are bare root-level
  siblings, the fallback footer is not nested in a paragraph, and the fragment
  closes without crossing paragraph/footer boundaries;
* normalized reference-regression bytes: exact current-render bytes after
  removing only the pieces the evidence explicitly does not pin (page-contextual
  footnote numbers, unobserved onclick arguments, and the unobserved pre-footer
  <br> presence).

Negative controls pin the settled distinction that a lone empty footnote with
the normal blank-line fallback remains paragraph-wrapped, and that a backslash
followed by a space remains literal inside that paragraph.
"""
import hashlib
import json
import re
import subprocess
import sys
from html.parser import HTMLParser
from pathlib import Path

CENSUS = Path('/home/roku/.local/state/wikijump/muse-bhl/post-agy-finish/lanes/ref-census-cn')
sys.path.insert(0, str(CENSUS))
import census_compare_cn as cc

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]
PRIMARY_SOURCE = '[[footnote]][[/footnote]]\\'
PRIMARY_SHA256 = '64639d5bcedd6da792ebb1271581b57794302c8e4b60f2bab14c8c2664f02691'
T31_PAGE_SHA256 = '8a7712aa5464cd97ffb38eb64945e22334cab490d421ab56d6be31d7e63b6103'
BEFORE_SHA256 = 'db872cf56dd844d7e2f5361fe61aa283994717bc0d35876c4cdc31bf58258ffe'
BARE_CASES = {
    'primary-trailing-continuation',
    'nonempty-trailing-continuation',
    'two-refs-trailing-continuation',
    'text-lead-trailing-continuation',
}
WRAPPED_CASES = {'plain-control-empty', 'slash-space-control'}


def run_batch(cases):
    payload = ''.join(json.dumps({'id': c['id'], 'source': c['source']}, ensure_ascii=False) + '\n'
                      for c in cases)
    proc = subprocess.run(['php', str(ROOT / 'harness' / 'batch.php'), 'render'],
                          input=payload, text=True, capture_output=True, cwd=ROOT, timeout=300)
    if proc.returncode:
        sys.stderr.write(proc.stderr)
        sys.exit(proc.returncode)
    out = {}
    for line in proc.stdout.splitlines():
        if line.strip():
            row = json.loads(line)
            out[row['id']] = row.get('output', '')
    return out


def normalize_reference(html):
    """Remove evidence-free surface details, preserving relative number order."""
    html = html.rstrip('\n')
    html = re.sub(r' onclick="[^"]*"', '', html)
    nums = []
    for m in re.finditer(r'footnoteref-(\d+)|footnote-(\d+)|(<a\b[^>]*>)(\d+)(</a>)', html):
        n = next(g for g in (m.group(1), m.group(2), m.group(4)) if g)
        if n not in nums:
            nums.append(n)
    for i, n in enumerate(nums, 1):
        label = 'N' + str(i)
        html = html.replace('footnoteref-' + n, 'footnoteref-' + label)
        html = html.replace('footnote-' + n, 'footnote-' + label)
        html = re.sub(r'(<a\b[^>]*>)' + re.escape(n) + r'(</a>)', r'\1' + label + r'\2', html)
    # The frozen browser inspection could not observe whether this break was
    # present. Remove only the immediate pre-footer break from the byte pin.
    html = re.sub(r'(?:<br />)?\n(?=<div class="footnotes-footer">)', '', html)
    return html


class FragmentCheck(HTMLParser):
    VOID = {'area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'param', 'source', 'track', 'wbr'}

    def __init__(self):
        super().__init__(convert_charrefs=True)
        self.stack = []
        self.mismatches = []
        self.sups = []
        self.footer_inside_p = None
        self.footer_count = 0

    def handle_starttag(self, tag, attrs):
        attrs = dict(attrs)
        classes = set((attrs.get('class') or '').split())
        if tag == 'div' and 'footnotes-footer' in classes:
            self.footer_count += 1
            self.footer_inside_p = 'p' in self.stack
        if tag == 'sup' and 'footnoteref' in classes:
            self.sups.append({'root': not self.stack, 'inside_p': 'p' in self.stack})
        if tag not in self.VOID:
            self.stack.append(tag)

    def handle_endtag(self, tag):
        if tag in self.VOID:
            return
        if not self.stack or self.stack[-1] != tag:
            self.mismatches.append('unmatched </%s> with stack %r' % (tag, self.stack[-4:]))
            if tag in self.stack:
                while self.stack and self.stack[-1] != tag:
                    self.stack.pop()
                if self.stack:
                    self.stack.pop()
            return
        self.stack.pop()

    def close(self):
        super().close()
        if self.stack:
            self.mismatches.append('unclosed stack %r' % self.stack)


def structural_failures(cid, html):
    chk = FragmentCheck()
    chk.feed(html)
    chk.close()
    failures = []
    if chk.mismatches:
        failures.append('tag-boundary:' + ';'.join(chk.mismatches))
    if chk.footer_count != 1:
        failures.append('footer-count=%d' % chk.footer_count)
    if chk.footer_inside_p is not False:
        failures.append('footer-inside-p=%r' % chk.footer_inside_p)
    if not chk.sups:
        failures.append('no-footnoteref')
    if cid in BARE_CASES:
        bad = [x for x in chk.sups if not x['root'] or x['inside_p']]
        if bad:
            failures.append('footnote-refs-not-bare-root=%r' % bad)
        if re.search(r'<p(?:\s[^>]*)?>\s*</p>', html):
            failures.append('stray-empty-paragraph')
    if cid in WRAPPED_CASES:
        bad = [x for x in chk.sups if not x['inside_p']]
        if bad:
            failures.append('control-footnote-refs-not-in-p=%r' % bad)
    if cid == 'slash-space-control' and '\\</p>' not in html:
        failures.append('slash-space-literal-not-in-paragraph')
    if cid == 'nonempty-trailing-continuation' and '<div class="footnote-footer"' in html:
        foot = html.split('<div class="footnotes-footer">', 1)[-1]
        body = html.split('<div class="footnotes-footer">', 1)[0]
        if '. x</div>' not in foot:
            failures.append('nonempty-body-missing-footer-x')
        if '>x<' in body or body.rstrip().endswith('x'):
            failures.append('nonempty-body-x-leaked-to-body')
    return failures


def main():
    cases = [json.loads(l) for l in (HERE / 'cases.jsonl').read_text(encoding='utf-8').splitlines() if l.strip()]
    expected = json.loads((HERE / 'expected.json').read_text(encoding='utf-8'))
    sys.path.insert(0, str((ROOT) / 'conformance'))
    from stage2_purify import purify_stage2_map
    expected = purify_stage2_map(ROOT, expected)
    captures = json.loads((HERE / 'captures.json').read_text(encoding='utf-8'))
    got = run_batch(cases)

    byte_fail = []
    for cid, want in expected.items():
        if normalize_reference(got.get(cid, '')) != normalize_reference(want):
            byte_fail.append(cid)

    structural_fail = {cid: structural_failures(cid, got.get(cid, '')) for cid in expected}
    structural_fail = {cid: xs for cid, xs in structural_fail.items() if xs}

    # Live serves the purified fragment. There is no raw live byte capture for
    # 1160, but the same structural oracle must survive exactly one
    # purifyHtml/libtidy-equivalent pass over the reference output.
    purify_fail = {}
    tidy_fail = []
    for cid in expected:
        rc, tidy = cc.rc.run_tidy(got.get(cid, '').rstrip('\n'))
        cc.rc.cleanup_tidy_tmp()
        if rc != 0:
            tidy_fail.append(cid)
            continue
        xs = structural_failures(cid, tidy)
        if xs:
            purify_fail[cid] = xs

    validity_fail = []
    for cid, cap in captures.items():
        if hashlib.sha256(cap['source'].encode()).hexdigest() != cap['source_sha256']:
            validity_fail.append(cid + ':source-sha')
        if not (cap['valid'] and cap['stable'] is None and cap['saved_source_matches']):
            validity_fail.append(cid + ':validity')
    if hashlib.sha256(PRIMARY_SOURCE.encode()).hexdigest() != PRIMARY_SHA256:
        validity_fail.append('primary-source-constant')
    if captures['1160-primary']['source'] != PRIMARY_SOURCE:
        validity_fail.append('primary-source-capture')
    if captures['1160-primary']['source_sha256'] != PRIMARY_SHA256:
        validity_fail.append('primary-capture-sha')
    if captures['t31-page-context']['source_sha256'] != T31_PAGE_SHA256:
        validity_fail.append('t31-page-sha')

    before = (HERE / 'Paragraph.php.before-refcorr78').read_bytes()
    before_sha_ok = hashlib.sha256(before).hexdigest() == BEFORE_SHA256
    proc = subprocess.run(['git', 'show', 'snapshot-95:text-wiki/Text/Wiki/Parse/Default/Paragraph.php'],
                          cwd=ROOT, capture_output=True)
    before_tag_ok = proc.returncode == 0 and proc.stdout == before

    print('REFCORR78 finding: 1160 fallback-footnoteblock lead-in structure')
    print('  normalized reference-render pins: %d/%d failures=%s'
          % (len(expected) - len(byte_fail), len(expected), byte_fail))
    print('  structural oracle:                %d/%d failures=%s'
          % (len(expected) - len(structural_fail), len(expected), structural_fail))
    print('  one-purify structural oracle:     %d/%d failures=%s tidy=%s'
          % (len(expected) - len(purify_fail), len(expected), purify_fail, tidy_fail))
    print('  frozen capture validity/SHA:      %d/%d failures=%s'
          % (len(captures) - len(validity_fail), len(captures), validity_fail))
    print('  before-copy chain:                sha256=%s snapshot-95=%s' % (before_sha_ok, before_tag_ok))
    print('  evidence caveat:                  no raw outerHTML; numbers/onclick/pre-footer-br are not live-pinned')
    print('  named remainder:                  empty-centred footnote-only parentage left open by coordinator decision')
    if byte_fail or structural_fail or purify_fail or tidy_fail or validity_fail or not before_sha_ok or not before_tag_ok:
        sys.exit(1)


if __name__ == '__main__':
    main()
