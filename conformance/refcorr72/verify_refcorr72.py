#!/usr/bin/env python3
"""Verify the REFCORR72 measurement-closure pins against the current checkout."""
import json
import re
import subprocess
import sys
from pathlib import Path

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]
REF70 = ROOT / 'conformance' / 'refcorr70'
MARKER_RE = re.compile(r'þmodule\s+"Rate"þ')
WIDGET_RE = re.compile(r'<div class="page-rate-widget-box">.*?</div>', re.S)


def load_jsonl(path):
    return [json.loads(l) for l in path.read_text(encoding='utf-8').splitlines() if l.strip()]


def run_batch(mode, cases):
    payload = ''.join(json.dumps({'id': c['id'], 'source': c['source']}, ensure_ascii=False) + '\n' for c in cases)
    proc = subprocess.run(['php', str(ROOT / 'harness' / 'batch.php'), mode], input=payload,
                          text=True, capture_output=True, cwd=ROOT, timeout=300)
    if proc.returncode:
        sys.stderr.write(proc.stderr)
        sys.exit(proc.returncode)
    got = {}
    for line in proc.stdout.splitlines():
        if line.strip():
            row = json.loads(line)
            got[row['id']] = row.get('output', row.get('error', ''))
    return got


def norm_attrs(match):
    tag, rest = match.group(1), match.group(2)
    attrs = re.findall(r"""([^\s=/]+)(?:\s*=\s*("[^"]*"|'[^']*'))?""", rest)
    fixed = sorted((name, '' if value in ('""', "''") else value) for name, value in attrs)
    rendered = ''.join(f' {name}={value}' if value else f' {name}' for name, value in fixed)
    return f'<{tag}{rendered}>'


def probe_norm(html_text):
    preserved = []
    def keep(match):
        preserved.append(match.group(0))
        return f'\x00PRE{len(preserved) - 1}\x00'
    text = re.sub(r'<pre\b.*?</pre>', keep, html_text, flags=re.S)
    text = re.sub(r'&#(\d+);', lambda m: chr(int(m.group(1))), text)
    text = re.sub(r'&#x([0-9a-fA-F]+);', lambda m: chr(int(m.group(1), 16)), text)
    text = text.replace('&nbsp;', '\u00a0')
    text = re.sub(r'\b(wiki-tab-|wiki-tabview-|wiki-tab-0-)[0-9a-f-]{4,}', r'\1X', text)
    text = re.sub(r'wiki-tabview-\S+?(?=[ "<])', 'wiki-tabview-X', text)
    text = re.sub(r'wiki-tab-\S+?(?=[ "<])', 'wiki-tab-X', text)
    text = re.sub(r'wiki-tab-0-\d+', 'wiki-tab-X', text)
    text = re.sub(r'\bdata-(delta|timestamp)="[^"]*"', '', text)
    text = re.sub(r'time_\d+', 'time_X', text)
    text = re.sub(r'<script[^>]*>.*?</script>', '', text, flags=re.S)
    text = text.replace(' class="newpage"', '')
    text = re.sub(r'\s+', ' ', text)
    text = re.sub(r'<([a-zA-Z0-9]+)((?:\s+[^<>]*?)?)\s*/?>', norm_attrs, text)
    text = text.strip()
    for index, chunk in enumerate(preserved):
        chunk = re.sub(r'&#(\d+);', lambda m: chr(int(m.group(1))), chunk)
        text = text.replace(f'\x00PRE{index}\x00', chunk)
    return text


def canonical(html_text):
    h = (html_text or '').replace('\r\n', '\n').replace('\r', '\n')
    h = re.sub(r' rel="nofollow"', '', h)
    h = re.sub(r' id="toc\d+"', ' id="tocN"', h)
    h = re.sub(r' id="u-[a-zA-Z0-9_-]+"', ' id="u-X"', h)
    h = re.sub(r'bibcite-\d+-\d+a', 'bibcite-N', h)
    h = re.sub(r'collapsible-block-\d+-(folded|unfolded)', r'collapsible-block-\1', h)
    h = re.sub(r'gallery-box-\d+', 'gallery-box-X', h)
    h = re.sub(r'wiki-tabview-[0-9a-f]+', 'wiki-tabview-X', h)
    h = re.sub(r'wiki-tab-\d+-\d+', 'wiki-tab-X', h)
    h = re.sub(r'<a name="([^"]*)" id="([^"]*)"></a>', r'<a id="\2"></a>', h)
    h = re.sub(r'<a name="([^"]*)"></a>', r'<a id="\1"></a>', h)
    h = re.sub(r'<!--.*?-->', '', h, flags=re.S)
    h = re.sub(r' onclick="[^"]*"', '', h)
    h = re.sub(r' +>', '>', h)
    h = probe_norm(h)
    h = h.replace('\u00a0', ' ').replace('&quot;', '"')
    h = re.sub(r'\s+', ' ', h)
    h = re.sub(r'>\s+<', '><', h)
    h = re.sub(r'<br\s*/?>', '<br />', h)
    h = re.sub(r'(<a [^>]*\bhref="/[^"]+"[^>]*>)[^<]+(</a>)', r'\1TITLE\2', h)
    return h.strip()


def rate_widget(html):
    widgets = WIDGET_RE.findall(html or '')
    if not widgets:
        return None
    return widgets[0]


def substitute_rate(render, widget):
    if widget is None:
        return render
    return MARKER_RE.sub(lambda _m: widget, render or '')


def observations(html):
    out = {}
    m = re.search(r'(\d+)LN5', html or '')
    if m:
        out['before_ln5'] = m.group(1)
    out['after_s6ms'] = re.findall(r'</div>(\d+)o&lt;1S', html or '')
    return out


def mask_named_exact_residue(html):
    h = re.sub(r'S\d{2}LN5', 'SXXLN5', html or '')
    h = re.sub(r'</div>\d{3}o&lt;1S', '</div>XXXo&lt;1S', h)
    return h


def main():
    cases = load_jsonl(HERE / 'cases.jsonl')
    expected = json.loads((HERE / 'expected.json').read_text(encoding='utf-8'))
    captures = json.loads((HERE / 'captures.json').read_text(encoding='utf-8'))
    expected_tokens = {r['id']: r['output'] for r in load_jsonl(HERE / 'tokens.jsonl')}
    ref70_caps = json.loads((REF70 / 'captures.json').read_text(encoding='utf-8'))
    ref70_expected = json.loads((REF70 / 'expected.json').read_text(encoding='utf-8'))

    got_render = run_batch('render', cases)
    got_tokens = run_batch('tokens', cases)
    got_render = {cid: value.rstrip('\n') for cid, value in got_render.items()}

    byte_fail = [cid for cid, want in expected.items() if got_render.get(cid) != want]
    token_fail = [cid for cid, want in expected_tokens.items() if got_tokens.get(cid) != want]
    invalid = [cid for cid, cap in captures.items()
               if not (cap.get('stable') and cap.get('saved_source_matches') and cap.get('valid'))]

    substituted = {}
    for cid, cap in captures.items():
        substituted[cid] = substitute_rate(got_render.get(cid, ''), rate_widget(cap.get('html', '')))

    exact_ids = ['fnb-before', 'fnb-after', 'newline-ladder']
    exact_fail = [cid for cid in exact_ids if substituted.get(cid) != captures[cid].get('html', '')]

    canonical_fail = []
    for cid in exact_ids:
        if canonical(captures[cid]['html']) != canonical(substituted[cid]):
            canonical_fail.append(cid)

    fnb_fail = []
    for cid in ['fnb-before', 'fnb-after']:
        want = '<p><span style="font-size:large;">1x</span></p>'
        if captures[cid]['html'] != want or substituted[cid] != want:
            fnb_fail.append(cid)

    ladder_fail = []
    ladder_html = captures['newline-ladder']['html']
    if '</div>3x</p>' not in ladder_html or '</div>3x</p>' not in substituted['newline-ladder']:
        ladder_fail.append('digit-3')
    if len(json.loads(got_tokens['newline-ladder'])) != 21:
        ladder_fail.append('token-count')
    if any(tok[0] in ('Footnoteblock',) for tok in json.loads(got_tokens['newline-ladder']).values()):
        ladder_fail.append('unexpected-footnoteblock-token')

    exact = captures['exact-nofnb']['html']
    exact_ref = substituted['exact-nofnb']
    exact_failures = []
    if exact != ref70_caps['exact']['html']:
        exact_failures.append('ablated-live-differs-from-unablated-live')
    if got_render['exact-nofnb'] != ref70_expected['exact']:
        exact_failures.append('ablated-reference-differs-from-unablated-reference')
    obs_live = observations(exact)
    obs_ref = observations(exact_ref)
    if obs_live.get('before_ln5') != '70' or obs_live.get('after_s6ms') != ['937', '937']:
        exact_failures.append('live-digit-pin')
    if obs_ref.get('before_ln5') != '68' or obs_ref.get('after_s6ms') != ['917', '917']:
        exact_failures.append('reference-digit-pin')
    if len(exact) != len(exact_ref):
        exact_failures.append('exact-length-difference')
    else:
        char_diffs = [(i, exact_ref[i], exact[i]) for i in range(len(exact)) if exact[i] != exact_ref[i]]
        if [(r, l) for _i, r, l in char_diffs] != [('6', '7'), ('8', '0'), ('1', '3'), ('1', '3')]:
            exact_failures.append('non-digit-or-extra-byte-difference')
    exact_masked_fail = []
    if canonical(mask_named_exact_residue(exact)) != canonical(mask_named_exact_residue(exact_ref)):
        exact_masked_fail.append('exact-nofnb')

    zero_family_fail = []
    for cid in ['fnb-before', 'fnb-after', 'exact-nofnb', 'newline-ladder']:
        toks = json.loads(got_tokens[cid])
        if any(tok[0] == 'Footnoteblock' for tok in toks.values()):
            zero_family_fail.append(cid)

    print('REFCORR72 pins: 4 immutable measurement-closure probes checked')
    print('  capture validity:                   %d/%d  failures=%s' % (len(captures) - len(invalid), len(captures), invalid))
    print('  expected-render byte pins:          %d/%d  failures=%s' % (len(expected) - len(byte_fail), len(expected), byte_fail))
    print('  expected-token byte pins:           %d/%d  failures=%s' % (len(expected_tokens) - len(token_fail), len(expected_tokens), token_fail))
    print('  direct live fidelity controls:      %d/%d  failures=%s' % (len(exact_ids) - len(exact_fail), len(exact_ids), exact_fail))
    print('  one-purify canonical controls:      %d/%d  failures=%s' % (len(exact_ids) - len(canonical_fail), len(exact_ids), canonical_fail))
    print('  empty-footnoteblock zero-shift:     %s  failures=%s' % ('pass' if not fnb_fail else 'fail', fnb_fail))
    print('  newline-ladder zero-shift:          %s  failures=%s' % ('pass' if not ladder_fail else 'fail', ladder_fail))
    print('  exact-ablation digit residue pin:   %s  failures=%s' % ('pass' if not exact_failures else 'fail', exact_failures))
    print('  exact ablation masked canonical:    %s  failures=%s' % ('pass' if not exact_masked_fail else 'fail', exact_masked_fail))
    print('  zero Footnoteblock token pin:       %s  failures=%s' % ('pass' if not zero_family_fail else 'fail', zero_family_fail))
    print('  adjudication: measurement closure; no parser correction (Footnoteblock and Newline/Paragraph invisible-allocation hypotheses ruled out)')
    if (byte_fail or token_fail or invalid or exact_fail or canonical_fail or fnb_fail or ladder_fail
            or exact_failures or exact_masked_fail or zero_family_fail):
        sys.exit(1)


if __name__ == '__main__':
    main()
