#!/usr/bin/env python3
"""Verify the REFCORR82 nested-empty-div disappearance pins."""
import hashlib
import json
import shutil
import subprocess
import sys
import tempfile
from html.parser import HTMLParser
from pathlib import Path

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]
CENSUS = Path('/home/roku/.local/state/wikijump/muse-bhl/post-agy-finish/lanes/ref-census-cn')
sys.path.insert(0, str(CENSUS))
import census_compare_cn as cc

CORRECTIONS = ['1117-target']
VARIATIONS = ['1117-between-paragraphs', 'variation-target-blank']
CONTROLS = [
    'control-single-one-line',
    'control-text-siblings-inline',
    'control-text-siblings-lines',
    'control-nonempty-nested',
    'control-nonempty-nested-balanced',
    'control-empty-class',
    'control-outer-class',
    'control-outer-text',
    'control-valid-empty',
]
SUPERSEDED = ['control-valid-nested-empty']
BEFORE_SHA256 = '4b8a082eb64754da99fce8f487b17c2da3c8bf5d6dccad1b1d2433fd864859b1'
FULL_OUTERHTML_SHA256 = 'a944b2e41149306ea53b6836a11a284b920be2ce6e4096e6dcc7f7f4948dcb27'
PAGE_CONTENT_SHA256 = 'fcfce89d147ea7126e5603dcdaa4f24d1efdccf23846682e7bafc440a1b95762'
PAGE_SOURCE_SHA256 = '2ca221fc887edcb87fb58aa32a2b4d0ce4cc09cf25ab17a39125e635d21f0cfd'
EXPECTED_TOP_LEVEL = ['h1#toc0', 'div.collapsible-block', 'p', 'div.footnotes-footer']


def load_jsonl(path):
    return [json.loads(line) for line in path.read_text(encoding='utf-8').splitlines() if line.strip()]


def run_batch(root, mode, cases):
    payload = ''.join(json.dumps({'id': c['id'], 'source': c['source']}, ensure_ascii=False) + '\n'
                      for c in cases)
    proc = subprocess.run(['php', str(root / 'harness' / 'batch.php'), mode],
                          input=payload, text=True, capture_output=True, cwd=root, timeout=180)
    if proc.returncode:
        sys.stderr.write(proc.stderr)
        sys.exit(proc.returncode)
    out = {}
    for line in proc.stdout.splitlines():
        if line.strip():
            row = json.loads(line)
            out[row['id']] = row.get('output', '')
    return out


def baseline_tree():
    tmp = tempfile.TemporaryDirectory(prefix='refcorr82-base-')
    base = Path(tmp.name)
    for name in ('text-wiki', 'harness', 'wikidot-root'):
        shutil.copytree(ROOT / name, base / name)
    shutil.copyfile(HERE / 'Div.php.before-refcorr82',
                    base / 'text-wiki' / 'Text' / 'Wiki' / 'Parse' / 'Default' / 'Div.php')
    return tmp, base


def canonical_reference(html):
    rc, tidy = cc.rc.run_tidy(html)
    cc.rc.cleanup_tidy_tmp()
    if rc != 0:
        raise RuntimeError('reference purify pass failed')
    return cc.canonical_census(tidy)


class PageContentFacts(HTMLParser):
    def __init__(self):
        super().__init__(convert_charrefs=True)
        self.depth = 0
        self.top = []
        self.text = []

    def handle_starttag(self, tag, attrs):
        if self.depth == 0:
            attr = dict(attrs)
            desc = tag
            if attr.get('id'):
                desc += '#' + attr['id']
            if attr.get('class'):
                desc += '.' + attr['class'].split()[0]
            self.top.append(desc)
        self.depth += 1

    def handle_endtag(self, tag):
        self.depth -= 1

    def handle_data(self, data):
        self.text.append(data)


def page_facts(html):
    parser = PageContentFacts()
    parser.feed(html)
    parser.close()
    return parser.top, ''.join(parser.text)


def token_rows(raw):
    return json.loads(raw)


def div_tokens(raw):
    rows = token_rows(raw)
    return [(int(tid), tok[1]) for tid, tok in rows.items() if tok[0] == 'Div']


def main():
    cases = load_jsonl(HERE / 'cases.jsonl')
    byid = {c['id']: c for c in cases}
    expected = json.loads((HERE / 'expected.json').read_text(encoding='utf-8'))
    captures = json.loads((HERE / 'captures.json').read_text(encoding='utf-8'))
    before_rows = {row['id']: row['output'] for row in load_jsonl(HERE / 'before-render.jsonl')}
    after_rows = {row['id']: row['output'] for row in load_jsonl(HERE / 'after-render.jsonl')}
    sys.path.insert(0, str(ROOT / 'conformance'))
    from stage2_purify import purify_stage2_map
    expected = purify_stage2_map(ROOT, expected)
    before_rows = purify_stage2_map(ROOT, before_rows)
    after_rows = purify_stage2_map(ROOT, after_rows)

    got_raw = run_batch(ROOT, 'render', cases)
    got = {cid: value.rstrip('\n') for cid, value in got_raw.items()}
    tokens = run_batch(ROOT, 'tokens', cases)

    source_fail = [c['id'] for c in cases
                   if hashlib.sha256(c['source'].encode()).hexdigest() != c['source_sha256']]
    byte_fail = [cid for cid, want in expected.items() if got.get(cid) != want]

    cap = captures['1117-target']
    capture_fail = []
    if cap['source'] != byid['1117-target']['source']:
        capture_fail.append('source')
    if hashlib.sha256(cap['source'].encode()).hexdigest() != cap['source_sha256']:
        capture_fail.append('source-sha')
    if cap['html'] != '' or hashlib.sha256(cap['html'].encode()).hexdigest() != cap['html_sha256']:
        capture_fail.append('zero-byte-pin')
    if cap['pin_kind'] != 'zero-byte-contribution-absence-claim':
        capture_fail.append('pin-kind')
    if cap['fragment_is_exact_dom_evidence'] is not False or cap['absence_is_exact_dom_evidence'] is not True:
        capture_fail.append('evidence-flags')
    if cap['full_outerhtml_sha256'] != FULL_OUTERHTML_SHA256:
        capture_fail.append('full-outerhtml-sha')
    if cap['page_content_inner_sha256'] != PAGE_CONTENT_SHA256:
        capture_fail.append('page-content-sha')
    if hashlib.sha256(cap['page_content_inner_html'].encode()).hexdigest() != cap['page_content_inner_sha256']:
        capture_fail.append('page-content-self-sha')
    if cap['page_source_sha256'] != PAGE_SOURCE_SHA256:
        capture_fail.append('page-source-sha')
    if hashlib.sha256(cap['page_source'].encode()).hexdigest() != cap['page_source_sha256']:
        capture_fail.append('page-source-self-sha')
    if cap['valid'] is not True or cap['stable'] is not None or cap['saved_source_matches'] is not True:
        capture_fail.append('validity-flags')

    absence_fail = []
    target_render = got.get('1117-target')
    if target_render != '' or '<div' in target_render.lower() or '[[div' in target_render.lower():
        absence_fail.append('standalone-render-not-empty')

    live_absence_fail = []
    top, text = page_facts(cap['page_content_inner_html'])
    if top != EXPECTED_TOP_LEVEL or cap['top_level_children'] != EXPECTED_TOP_LEVEL:
        live_absence_fail.append('top-level-children')
    if '[[div' in text.lower():
        live_absence_fail.append('literal-div-token-in-live-dom')
    if any(desc.startswith('div') and desc not in ('div.collapsible-block', 'div.footnotes-footer') for desc in top):
        live_absence_fail.append('unowned-top-level-div')
    if cap['page_source'].count(cap['source']) != 1:
        live_absence_fail.append('target-not-exactly-once-in-page-source')
    target_at = cap['page_source'].find(cap['source'])
    collapsible_end = cap['page_source'].find('y[[/collapsible]]')
    footnote_shape = cap['page_source'].find('[[div class=x]]')
    if not (collapsible_end != -1 and target_at > collapsible_end and footnote_shape > target_at):
        live_absence_fail.append('mid-page-context-order')

    canonical_fail = []
    live_canonical = cc.canonical_census(cap['html'])
    ref_canonical = canonical_reference(got.get('1117-target', ''))
    if live_canonical != ref_canonical:
        canonical_fail.append('1117-target')

    canonical_sanity_fail = []
    if canonical_reference('<div><div></div></div>') != '':
        canonical_sanity_fail.append('purify-pass-did-not-drop-empty-nested-div-fixture')

    tmp, base = baseline_tree()
    try:
        baseline_raw = run_batch(base, 'render', cases)
        baseline_stage1 = {cid: v.rstrip('\n') for cid, v in run_batch(base, 'render-raw', cases).items()}
    finally:
        tmp.cleanup()
    baseline = {cid: value.rstrip('\n') for cid, value in baseline_raw.items()}
    got_stage1 = {cid: value.rstrip('\n') for cid, value in run_batch(ROOT, 'render-raw', cases).items()}

    correction_fail = [cid for cid in CORRECTIONS if baseline_raw.get(cid) == got_raw.get(cid) and baseline_stage1.get(cid) == got_stage1.get(cid)]
    variation_fail = [cid for cid in VARIATIONS if baseline_raw.get(cid) == got_raw.get(cid) and baseline_stage1.get(cid) == got_stage1.get(cid)]
    control_identity_fail = [cid for cid in CONTROLS if baseline.get(cid) != got.get(cid)]
    superseded_byte_fail = [cid for cid in SUPERSEDED if got.get(cid) != '']
    before_replay_fail = [cid for cid, want in before_rows.items() if baseline.get(cid) != want]
    after_record_fail = [cid for cid, want in after_rows.items() if got.get(cid) != want]

    mechanism_fail = []
    target_divs = div_tokens(tokens['1117-target'])
    if [tid for tid, _opts in target_divs] != [1, 2, 3, 4]:
        mechanism_fail.append('target-div-token-ids')
    if [opts.get('type') for _tid, opts in target_divs] != ['start', 'end', 'start', 'end']:
        mechanism_fail.append('target-div-token-type-order')
    if any(not opts.get('vanished') for _tid, opts in target_divs):
        mechanism_fail.append('target-divs-not-all-vanished')
    valid_nested = div_tokens(tokens['control-valid-nested-empty'])
    if [opts.get('type') for _tid, opts in valid_nested] != ['start', 'end', 'start', 'end']:
        mechanism_fail.append('valid-nested-token-type-order')
    # REFCORR84 superseded this neighbouring control: the balanced
    # nested-empty shape is itself live-empty, so the final Tighten pass
    # now vanishes the outer pair as well as the inner pair.
    if any(not opts.get('vanished') for _tid, opts in valid_nested):
        mechanism_fail.append('valid-nested-not-all-vanished-after-refcorr84')
    outer_text = div_tokens(tokens['control-outer-text'])
    if any(opts.get('vanished') for _tid, opts in outer_text):
        mechanism_fail.append('text-bearing-outer-vanished')
    outer_class = div_tokens(tokens['control-outer-class'])
    if not outer_class or outer_class[0][1].get('args', {}).get('class') != 'x':
        mechanism_fail.append('outer-class-token-missing')
    if outer_class and outer_class[0][1].get('vanished'):
        mechanism_fail.append('class-bearing-outer-vanished')

    before = (HERE / 'Div.php.before-refcorr82').read_bytes()
    before_sha_ok = hashlib.sha256(before).hexdigest() == BEFORE_SHA256
    proc = subprocess.run(['git', 'show', 'snapshot-102:text-wiki/Text/Wiki/Parse/Default/Div.php'],
                          cwd=ROOT, capture_output=True)
    before_tag_ok = proc.returncode == 0 and proc.stdout == before

    print('REFCORR82 pins: 1 live-backed zero-byte correction + 2 mechanism variations + 9 nonregression controls + 1 superseded neighbour')
    print('  source hash pins:              %d/%d failures=%s' % (len(cases) - len(source_fail), len(cases), source_fail))
    print('  expected-render byte pins:     %d/%d failures=%s' % (len(expected) - len(byte_fail), len(expected), byte_fail))
    print('  frozen capture validity/SHA:   %s failures=%s' % ('pass' if not capture_fail else 'fail', capture_fail))
    print('  standalone absence oracle:     %s failures=%s' % ('pass' if not absence_fail else 'fail', absence_fail))
    print('  frozen live absence oracle:    %s failures=%s' % ('pass' if not live_absence_fail else 'fail', live_absence_fail))
    print('  one-purify canonical fidelity: %d/%d failures=%s' % (1 - len(canonical_fail), 1, canonical_fail))
    print('  canonicalization sanity:       %s failures=%s' % ('pass' if not canonical_sanity_fail else 'fail', canonical_sanity_fail))
    print('  correction movement:           %d/%d failures=%s' % (len(CORRECTIONS) - len(correction_fail), len(CORRECTIONS), correction_fail))
    print('  mechanism variation movement:  %d/%d failures=%s' % (len(VARIATIONS) - len(variation_fail), len(VARIATIONS), variation_fail))
    print('  control byte identity:         %d/%d failures=%s' % (len(CONTROLS) - len(control_identity_fail), len(CONTROLS), control_identity_fail))
    print('  superseded neighbour empty:    %s failures=%s' % ('pass' if not superseded_byte_fail else 'fail', superseded_byte_fail))
    print('  before-render replay pins:     %d/%d failures=%s' % (len(before_rows) - len(before_replay_fail), len(before_rows), before_replay_fail))
    print('  after-render record pins:      %d/%d failures=%s' % (len(after_rows) - len(after_record_fail), len(after_rows), after_record_fail))
    print('  token mechanism pins:          %s failures=%s' % ('pass' if not mechanism_fail else 'fail', mechanism_fail))
    print('  before-copy chain:             sha256=%s snapshot-102=%s' % (before_sha_ok, before_tag_ok))
    print('  evidence caveat:               live absence is mid-page grouped evidence; standalone empty render is the mandated correction target, not a separate live probe')
    if (source_fail or byte_fail or capture_fail or absence_fail or live_absence_fail or canonical_fail
            or canonical_sanity_fail or correction_fail or variation_fail or control_identity_fail
            or before_replay_fail or after_record_fail or mechanism_fail or superseded_byte_fail or not before_sha_ok or not before_tag_ok):
        sys.exit(1)


def opts_vanished(row):
    return bool(row[1].get('vanished'))


if __name__ == '__main__':
    main()
