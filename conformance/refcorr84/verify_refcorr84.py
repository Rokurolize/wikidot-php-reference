#!/usr/bin/env python3
"""Verify the REFCORR84 invisible-only empty-element propagation pins."""
import hashlib
import json
import subprocess
import sys
from pathlib import Path

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]

sys.path.insert(0, str(HERE.parent))
from replay_predecessor import replay_predecessor
CENSUS = Path('/home/roku/.local/state/wikijump/muse-bhl/post-agy-finish/lanes/ref-census-cn')
sys.path.insert(0, str(CENSUS))
import census_compare_cn as cc

CORRECTIONS = ['968-target', '970-target', '1041-target']
VARIATIONS = [
    'variation-968-between-paragraphs',
    'variation-970-between-paragraphs',
    'variation-1041-triple-nested',
    'variation-rawpair-unattributed-div',
    'variation-size-unattributed-div',
    'variation-a2-scored-inner-emptydiv',
    'variation-div-inner-emptyspan',
    'variation-div-inner-emptyspan-ws',
    'variation-div-inner-attributed-ws-span',
    'variation-div-inner-comment-indent',
    'variation-div-inner-emptystrong',
    'variation-div-inner-emptyemphasis',
    'variation-div-inner-emptyunderline',
    'variation-div-inner-emptysup',
    'variation-div-inner-emptysub',
    'variation-div-inner-wssize',
    'variation-div-inner-padded-tt',
    'variation-span-inner-attributed-ws-span',
    'variation-span-inner-plain-wsspan',
    'variation-span-inner-emptysize',
    'variation-span-inner-wssize',
    'variation-span-inner-emptyraw',
    'variation-span-inner-emptytt',
    'variation-span-inner-padded-tt',
    'variation-span-inner-emptystrong',
    'variation-span-inner-emptyemphasis',
    'variation-span-inner-emptyunderline',
    'variation-span-inner-emptysup',
    'variation-span-inner-emptysub',
    'variation-div-inner-emptyraw4',
    'variation-span-inner-emptyraw4',
    'variation-span-inner-crossline-emptyraw',
    'variation-div-inner-angle-emptyraw',
    'variation-span-inner-angle-emptyraw',
    'variation-span-inner-plain-emptydiv',
    'variation-span-inner-scored-emptydiv',
]
CONTROLS = [
    'control-nonempty-div',
    'control-nonempty-nested-div',
    'control-attributed-outer-nested-empty-div',
    'control-tt-empty-paragraph-root',
    'control-970-attributed-div',
    'control-rawpair-attributed-div',
    'control-size-attributed-div',
    'control-spans-nested-text',
    'control-1041-attributed-span',
    'control-empty-span-solo',
    'control-centred-empty-span',
    'control-refcorr82-stranded',
    'control-scored-outer-nested-empty-boundary',
    'control-module-body-balanced-empty',
    'control-visible-text-div-tt',
    'control-visible-text-span-nested-empty',
    'control-div-inner-attributed-emptydiv',
    'control-div-inner-attributed-emptyspan',
    'control-span-inner-attributed-emptyspan',
    'control-div-inner-emptystrike-visible',
    'control-span-inner-emptystrike-visible',
    'control-div-inner-literal-color',
    'control-span-inner-literal-color',
    'control-div-inner-padded-strong-literal',
    'control-span-inner-padded-strong-literal',
    'control-size-outer-emptyspan',
    'control-span-inner-comment-linebreaks',
    'control-div-inner-empty-divalign',
]
BEFORE_SHA256 = '55fa48c0b889ca4f5e7cf79bb30cf4e583b845eeb144929d7c687f688ce28622'
PROBE_A_SHA256 = 'a30cc5b67587a398220ff49cb1f53dd511772847d33d691125b28328cb36ea23'
PROBE_C_SHA256 = '2c5f9b29b0f9d6bf3c01079a52e5ace81c0615ba30765616c814ba1bb738b789'
PROBE_A_SOURCE_SHA256 = '4e9511a36fed739bfcd73bcab4ba8b2baa88c536736d9e69e49d6b9a36f5dee5'
PROBE_C_SOURCE_SHA256 = '86b7910f0c5490d5a0a755c76315a33509e4dd336e44faf6aec55d47483472af'


def load_jsonl(path):
    return [json.loads(line) for line in path.read_text(encoding='utf-8').splitlines() if line.strip()]


def run_batch(root, mode, cases):
    payload = ''.join(json.dumps({'id': c['id'], 'source': c['source']}, ensure_ascii=False) + '\n'
                      for c in cases)
    proc = subprocess.run(['php', str(root / 'harness' / 'batch.php'), mode],
                          input=payload, text=True, capture_output=True, cwd=root, timeout=300)
    if proc.returncode:
        sys.stderr.write(proc.stderr)
        sys.exit(proc.returncode)
    out = {}
    for line in proc.stdout.splitlines():
        if line.strip():
            row = json.loads(line)
            out[row['id']] = row.get('output', '')
    return out


def run_probe_source(root, cases):
    payload = ''.join(json.dumps({'id': c['id'], 'source': c['source']}, ensure_ascii=False) + '\n'
                      for c in cases)
    proc = subprocess.run(['php', str(root / 'harness' / 'probe-source.php')],
                          input=payload, text=True, capture_output=True, cwd=root, timeout=300)
    if proc.returncode:
        sys.stderr.write(proc.stderr)
        sys.exit(proc.returncode)
    out = {}
    for line in proc.stdout.splitlines():
        if line.strip():
            row = json.loads(line)
            out[row['id']] = row
    return out


def canonical_reference(html):
    rc, tidy = cc.rc.run_tidy(html)
    cc.rc.cleanup_tidy_tmp()
    if rc != 0:
        raise RuntimeError('reference purify pass failed')
    return cc.canonical_census(tidy)


def placeholders(text):
    return set(int(x) for x in __import__('re').findall(r'<FF>(\d+)<FF>', text))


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
    after_rows = purify_stage2_map(ROOT, after_rows)

    got_raw = run_batch(ROOT, 'render', cases)
    got = {cid: value.rstrip('\n') for cid, value in got_raw.items()}
    tokens = run_batch(ROOT, 'tokens', cases)
    postparse = run_probe_source(ROOT, [byid[cid] for cid in CORRECTIONS + ['variation-a2-scored-inner-emptydiv', 'control-module-body-balanced-empty']])

    source_fail = [c['id'] for c in cases
                   if hashlib.sha256(c['source'].encode()).hexdigest() != c['source_sha256']]
    # REFCORR88 addendum: Rokurolize/ftml#2251 settled from saved live pages
    # that an empty [[size ...]][[/size]] inside an attributed div renders
    # no <p></p> shell (<div class="x"></div>). Keep expected.json and
    # after-render.jsonl untouched as historical snapshot-106 provenance.
    SUPERSEDED_REFCORR88 = {'control-size-attributed-div': '<div class="x"></div>'}
    # REFCORR101 addendum: Rokurolize/wikidot-php-reference#95 (ftml#2131)
    # settled from saved live page ftml-mw03-t5-scored-div-20261208-183238-70b90be7
    # (page_id=1470239566, rev 0 / revision_id=1548884738) that an attributeless
    # scored [[div_]] wrapping an empty [[div]] vanishes to "" just like unscored
    # [[div]], matching live libtidy drop-empty-elements. Keep expected.json and
    # before/after-render.jsonl untouched as historical snapshot-106 provenance.
    SUPERSEDED_REFCORR101 = {'control-scored-outer-nested-empty-boundary': ''}
    # REFCORR107 (S03b) addendum: live Wikidot (inline3/tt/captures::tt17)
    # confirms empty {{}} renders "" (and <div class="x"></div> inside an
    # attributed div, matching control-size-attributed-div from REFCORR88)
    # rather than leaving a bare <p></p> shell. Keep expected.json and
    # before/after-render.jsonl untouched as historical provenance.
    SUPERSEDED_REFCORR107 = {
        'control-tt-empty-paragraph-root': '',
        'control-970-attributed-div': '<div class="x"></div>',
    }
    # REFCORR126 (#209) addendum: live Wikidot retains <p></p> for `@@@@ @@@@`
    # across Stage 2 tidy, so control-rawpair-attributed-div renders
    # `<div class="x">\n<p></p>\n</div>` (matching expected.json before bare
    # libtidy.so.58 erasure).
    SUPERSEDED_REFCORR126 = {
        'control-rawpair-attributed-div': '<div class="x">\n<p></p>\n</div>',
    }
    SUPERSEDED_CURRENT = {**SUPERSEDED_REFCORR88, **SUPERSEDED_REFCORR101, **SUPERSEDED_REFCORR107, **SUPERSEDED_REFCORR126}
    overrides = json.loads((HERE.parent / 'superseded_overrides.json').read_text(encoding='utf-8'))
    SUPERSEDED_CURRENT.update({cid: pin['expected_html'] for cid, pin in overrides[HERE.name].items()})
    byte_fail = [cid for cid, want in expected.items()
                 if got.get(cid) != SUPERSEDED_CURRENT.get(cid, want)]

    capture_fail = []
    cap968 = captures['968-target']
    cap970 = captures['970-target']
    cap1041 = captures['1041-target']
    afile = Path(cap968['capture_file'])
    cfile = Path(cap970['capture_file'])
    if not afile.is_file() or hashlib.sha256(afile.read_bytes()).hexdigest() != PROBE_A_SHA256:
        capture_fail.append('probe-a-file-sha')
    if not cfile.is_file() or hashlib.sha256(cfile.read_bytes()).hexdigest() != PROBE_C_SHA256:
        capture_fail.append('probe-c-file-sha')
    if afile.is_file() and len(afile.read_bytes()) != cap968['capture_bytes']:
        capture_fail.append('probe-a-byte-count')
    if cfile.is_file() and len(cfile.read_bytes()) != cap970['capture_bytes']:
        capture_fail.append('probe-c-byte-count')
    if cap968['capture_sha256'] != PROBE_A_SHA256 or cap968['capture_file_sha256_verified'] != PROBE_A_SHA256:
        capture_fail.append('probe-a-recorded-sha')
    if cap970['capture_sha256'] != PROBE_C_SHA256 or cap970['capture_file_sha256_verified'] != PROBE_C_SHA256:
        capture_fail.append('probe-c-recorded-sha')
    if hashlib.sha256(cap968['page_source'].encode()).hexdigest() != PROBE_A_SOURCE_SHA256:
        capture_fail.append('probe-a-source-sha')
    if hashlib.sha256(cap970['page_source'].encode()).hexdigest() != PROBE_C_SOURCE_SHA256:
        capture_fail.append('probe-c-source-sha')
    for cid, cap in (('968-target', cap968), ('970-target', cap970), ('1041-target', cap1041)):
        if cap['source'] != byid[cid]['source']:
            capture_fail.append(cid + ':source')
        if hashlib.sha256(cap['source'].encode()).hexdigest() != cap['source_sha256']:
            capture_fail.append(cid + ':source-self-sha')
        if hashlib.sha256(cap['page_content_inner_html'].encode()).hexdigest() != cap['page_content_inner_sha256']:
            capture_fail.append(cid + ':page-content-self-sha')

    absence_fail = []
    if cap968['page_content_inner_html'].strip() != '':
        absence_fail.append('968-page-content-not-whitespace-only')
    if cap968['page_source'] != cap968['source']:
        absence_fail.append('968-page-source-not-standalone-target')
    if got.get('968-target') != '' or '<div' in got.get('968-target', '').lower():
        absence_fail.append('968-standalone-render-not-empty')
    context970 = '<p>PROBEC-970-ABOVE</p>\n<p>PROBEC-970-BELOW</p>'
    if context970 not in cap970['page_content_inner_html']:
        absence_fail.append('970-marker-paragraphs-not-adjacent')
    if cap970['page_source'].count(cap970['source']) != 1:
        absence_fail.append('970-target-not-exactly-once-in-page-source')
    if got.get('970-target') != '' or '<div' in got.get('970-target', '').lower() or '<p' in got.get('970-target', '').lower():
        absence_fail.append('970-standalone-render-not-empty')

    exact_fragment_fail = []
    context1041 = '<p>PROBEC-1041-ABOVE</p>\n<p>x</p>\n<p>PROBEC-1041-BELOW</p>'
    if context1041 not in cap1041['page_content_inner_html']:
        exact_fragment_fail.append('1041-context-fragment')
    if cap1041['live_fragment_html'] != '<p>x</p>':
        exact_fragment_fail.append('1041-live-fragment-record')
    if '<span' in cap1041['live_fragment_html'].lower():
        exact_fragment_fail.append('1041-live-fragment-has-span')
    if got.get('1041-target') != '<p>x</p>':
        exact_fragment_fail.append('1041-reference-fragment')

    canonical_fail = []
    for cid in CORRECTIONS:
        live_canonical = cc.canonical_census(captures[cid]['live_fragment_html'])
        ref_canonical = canonical_reference(got.get(cid, ''))
        if live_canonical != ref_canonical:
            canonical_fail.append(cid)

    canonical_sanity_fail = []
    if canonical_reference('<div><p></p>\n\n</div>') != '':
        canonical_sanity_fail.append('purify-pass-did-not-drop-empty-div-fixture')
    if canonical_reference('<p>x<span></span></p>') != '<p>x</p>':
        canonical_sanity_fail.append('purify-pass-did-not-drop-empty-span-fixture')

    # The predecessor predates unconditional purification. Compare its
    # original bytes directly, then purify once for final-render controls.
    baseline_raw = replay_predecessor(
        HERE, '67fe49d305465c469c78bfe6bdc4661f41a124d8',
        {'Tighten.php.before-refcorr84': 'text-wiki/Text/Wiki/Parse/Default/Tighten.php'},
        lambda tree, rows: run_batch(tree, 'render', rows), cases,
    )
    baseline_stage1 = {cid: v.rstrip('\n') for cid, v in baseline_raw.items()}
    baseline = purify_stage2_map(ROOT, baseline_stage1)
    got_stage1 = {cid: value.rstrip("\n") for cid, value in run_batch(ROOT, "render-raw", cases).items()}
    # REFCORR362 lets Tidy remove empty divs again. Check the original
    # Stage 1 movement on the two contemporary trees. Current final HTML
    # and token ownership are still checked independently above and below.
    historical = replay_predecessor(
        HERE, '066f09fff591ac91df20616beebe774d19b98b4f', {},
        lambda tree, rows: run_batch(tree, 'render', rows), cases,
    )
    moved = {cid for cid, html in historical.items() if html.rstrip('\n') != baseline_stage1[cid]}
    correction_fail = [cid for cid in CORRECTIONS if cid not in moved]
    variation_fail = [cid for cid in VARIATIONS if cid not in moved]
    control_identity_fail = [cid for cid in CONTROLS
                             if cid not in SUPERSEDED_CURRENT and baseline.get(cid) != got.get(cid)]
    before_replay_fail = [cid for cid, want in before_rows.items()
                          if baseline_stage1.get(cid) != want]
    after_record_fail = [cid for cid, want in after_rows.items()
                         if got.get(cid) != SUPERSEDED_CURRENT.get(cid, want)]

    role_inventory_fail = []
    if [c['id'] for c in cases if c['role'] == 'correction'] != CORRECTIONS:
        role_inventory_fail.append('correction-inventory')
    if [c['id'] for c in cases if c['role'] == 'variation'] != VARIATIONS:
        role_inventory_fail.append('variation-inventory')
    if [c['id'] for c in cases if c['role'] == 'control'] != CONTROLS:
        role_inventory_fail.append('control-inventory')

    mechanism_fail = []
    tok968 = json.loads(tokens['968-target'])
    if not all(tok968[str(tid)][1].get('vanished') for tid in (1, 2, 3, 4)):
        mechanism_fail.append('968-divs-not-all-vanished')
    # REFCORR362 preserves all wrappers for Tidy, including nested pairs.
    src968 = postparse['968-target']['post_parse_source']
    if (got_stage1['968-target'] != '<div><div></div></div>'
            or '<FF>3<FF>' not in src968 or '<FF>4<FF>' not in src968):
        mechanism_fail.append('968-inner-elements-missing-from-stage1')
    tok970 = json.loads(tokens['970-target'])
    if not tok970['1'][1].get('vanished') or not tok970['2'][1].get('vanished'):
        mechanism_fail.append('970-outer-div-not-vanished')
    src970 = postparse['970-target']['post_parse_source']
    if (got_stage1['970-target'] != '<div><p></p>\n\n</div>'
            or '<FF>3<FF>' not in src970 or '<FF>4<FF>' not in src970):
        mechanism_fail.append('970-empty-paragraph-elements-missing-from-stage1')
    src1041 = postparse['1041-target']['post_parse_source']
    # REFCORR351 p01 establishes two slots per authored span. Both nested
    # elements reach Tidy, which still yields the exact 1041 fragment above.
    if got_stage1['1041-target'] != '<p>x<span><span></span></span></p>':
        mechanism_fail.append('1041-nested-raw-spans')
    if src1041 != '<FF>5<FF>x<FF>3<FF><FF>1<FF><FF>2<FF><FF>4<FF><FF>6<FF>':
        mechanism_fail.append('1041-residual-source-shape')
    module_row = postparse['control-module-body-balanced-empty']
    module_tokens = module_row['tokens']
    if module_tokens['1'][1].get('module_body') != '[[div]]\n[[div]]\n[[/div]]\n[[/div]]':
        mechanism_fail.append('module-body-balanced-empty-not-preserved')
    attributed = json.loads(tokens['control-970-attributed-div'])
    if attributed['1'][1].get('vanished'):
        mechanism_fail.append('attributed-div-vanished')
    scored = json.loads(tokens['control-scored-outer-nested-empty-boundary'])
    if not scored['1'][1].get('vanished'):
        mechanism_fail.append('scored-div-boundary-not-vanished-refcorr101')
    a2 = json.loads(tokens['variation-a2-scored-inner-emptydiv'])
    if not all(a2[str(tid)][1].get('vanished') for tid in (1, 2, 3, 4)):
        mechanism_fail.append('a2-divs-not-all-vanished')
    if not a2['3'][1].get('scored') or not a2['4'][1].get('scored'):
        mechanism_fail.append('a2-inner-scored-flags-missing')
    srca2 = postparse['variation-a2-scored-inner-emptydiv']['post_parse_source']
    if (got_stage1['variation-a2-scored-inner-emptydiv'] != '<div><div></div></div>'
            or '<FF>3<FF>' not in srca2 or '<FF>4<FF>' not in srca2):
        mechanism_fail.append('a2-scored-inner-elements-missing-from-stage1')

    before = (HERE / 'Tighten.php.before-refcorr84').read_bytes()
    before_sha_ok = hashlib.sha256(before).hexdigest() == BEFORE_SHA256
    proc = subprocess.run(['git', 'show', 'snapshot-104:text-wiki/Text/Wiki/Parse/Default/Tighten.php'],
                          cwd=ROOT, capture_output=True)
    before_tag_ok = proc.returncode == 0 and proc.stdout == before

    print('REFCORR84 pins: %d live-backed corrections + %d mechanism variations + %d nonregression controls' % (len(CORRECTIONS), len(VARIATIONS), len(CONTROLS)))
    print('  source hash pins:              %d/%d failures=%s' % (len(cases) - len(source_fail), len(cases), source_fail))
    print('  expected-render byte pins:     %d/%d failures=%s' % (len(expected) - len(byte_fail), len(expected), byte_fail))
    print('  frozen capture validity/SHA:   %s failures=%s' % ('pass' if not capture_fail else 'fail', capture_fail))
    print('  live absence oracle:           %s failures=%s' % ('pass' if not absence_fail else 'fail', absence_fail))
    print('  exact live fragment oracle:    %s failures=%s' % ('pass' if not exact_fragment_fail else 'fail', exact_fragment_fail))
    print('  one-purify canonical fidelity: %d/%d failures=%s' % (len(CORRECTIONS) - len(canonical_fail), len(CORRECTIONS), canonical_fail))
    print('  canonicalization sanity:       %s failures=%s' % ('pass' if not canonical_sanity_fail else 'fail', canonical_sanity_fail))
    print('  historical correction movement:           %d/%d failures=%s' % (len(CORRECTIONS) - len(correction_fail), len(CORRECTIONS), correction_fail))
    print('  historical variation movement:  %d/%d failures=%s' % (len(VARIATIONS) - len(variation_fail), len(VARIATIONS), variation_fail))
    print('  control byte identity:         %d/%d failures=%s' % (len(CONTROLS) - len(control_identity_fail), len(CONTROLS), control_identity_fail))
    print('  before-render replay pins:     %d/%d failures=%s' % (len(before_rows) - len(before_replay_fail), len(before_rows), before_replay_fail))
    print('  after-render record pins:      %d/%d failures=%s' % (len(after_rows) - len(after_record_fail), len(after_rows), after_record_fail))
    print('  role inventory:                %s failures=%s' % ('pass' if not role_inventory_fail else 'fail', role_inventory_fail))
    print('  token/source mechanism pins:   %s failures=%s' % ('pass' if not mechanism_fail else 'fail', mechanism_fail))
    print('  before-copy chain:             sha256=%s snapshot-104=%s' % (before_sha_ok, before_tag_ok))
    print('  evidence caveat:               968/970 are exact absence readings; standalone zero-byte renders are mandated correction targets, while 1041 is exact live fragment evidence')
    if (source_fail or byte_fail or capture_fail or absence_fail or exact_fragment_fail or canonical_fail
            or canonical_sanity_fail or correction_fail or variation_fail or control_identity_fail
            or before_replay_fail or after_record_fail or role_inventory_fail or mechanism_fail or not before_sha_ok or not before_tag_ok):
        sys.exit(1)


if __name__ == '__main__':
    main()
