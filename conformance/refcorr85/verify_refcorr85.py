#!/usr/bin/env python3
"""Verify REFCORR85 (24 clusters / 62 live-contradicted cases + 10 controls)."""
import hashlib
import json
import shutil
import subprocess
import sys
import tempfile
from pathlib import Path

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]

RESTORE_MAP = {
    'Anchor.php.before-refcorr85': 'text-wiki/Text/Wiki/Parse/Default/Anchor.php',
    'Center.php.before-refcorr85': 'text-wiki/Text/Wiki/Parse/Default/Center.php',
    'Collapsible.parse.php.before-refcorr85': 'text-wiki/Text/Wiki/Parse/Default/Collapsible.php',
    'Date.php.before-refcorr85': 'text-wiki/Text/Wiki/Parse/Default/Date.php',
    'Expr.php.before-refcorr85': 'text-wiki/Text/Wiki/Parse/Default/Expr.php',
    'File.parse.php.before-refcorr85': 'text-wiki/Text/Wiki/Parse/Default/File.php',
    'Freelink.php.before-refcorr85': 'text-wiki/Text/Wiki/Parse/Default/Freelink.php',
    'Html.parse.php.before-refcorr85': 'text-wiki/Text/Wiki/Parse/Default/Html.php',
    'Ifexpr.php.before-refcorr85': 'text-wiki/Text/Wiki/Parse/Default/Ifexpr.php',
    'Iframe.parse.php.before-refcorr85': 'text-wiki/Text/Wiki/Parse/Default/Iframe.php',
    'Image.php.before-refcorr85': 'text-wiki/Text/Wiki/Parse/Default/Image.php',
    'Interwiki.php.before-refcorr85': 'text-wiki/Text/Wiki/Parse/Default/Interwiki.php',
    'List.php.before-refcorr85': 'text-wiki/Text/Wiki/Parse/Default/List.php',
    'Mathinline.parse.php.before-refcorr85': 'text-wiki/Text/Wiki/Parse/Default/Mathinline.php',
    'Module.php.before-refcorr85': 'text-wiki/Text/Wiki/Parse/Default/Module.php',
    'Paragraph.php.before-refcorr85': 'text-wiki/Text/Wiki/Parse/Default/Paragraph.php',
    'Raw.php.before-refcorr85': 'text-wiki/Text/Wiki/Parse/Default/Raw.php',
    'Strikethrough.php.before-refcorr85': 'text-wiki/Text/Wiki/Parse/Default/Strikethrough.php',
    'Tableadv.php.before-refcorr85': 'text-wiki/Text/Wiki/Parse/Default/Tableadv.php',
    'Tighten.php.before-refcorr85': 'text-wiki/Text/Wiki/Parse/Default/Tighten.php',
    'Url.php.before-refcorr85': 'text-wiki/Text/Wiki/Parse/Default/Url.php',
    'Embed.render.php.before-refcorr85': 'text-wiki/Text/Wiki/Render/Xhtml/Embed.php',
    'Heading.render.php.before-refcorr85': 'text-wiki/Text/Wiki/Render/Xhtml/Heading.php',
    'Html.render.php.before-refcorr85': 'text-wiki/Text/Wiki/Render/Xhtml/Html.php',
    'Mathinline.render.php.before-refcorr85': 'text-wiki/Text/Wiki/Render/Xhtml/Mathinline.php',
    'embed-default.php.before-refcorr85': 'wikidot-root/conf/wikiparser/embed/default.php',
    'batch.php.before-refcorr85': 'harness/batch.php',
}


def load_jsonl(path):
    return [json.loads(line) for line in path.read_text(encoding='utf-8').splitlines() if line.strip()]


def run_batch(tree_root, mode, cases):
    payload = ''.join(
        json.dumps({'id': c['id'], 'source': c['source'], 'page': c.get('page', '')}, ensure_ascii=False) + '\n'
        for c in cases
    )
    proc = subprocess.run(['php', str(tree_root / 'harness' / 'batch.php'), mode],
                          input=payload, text=True, capture_output=True, cwd=tree_root, timeout=180)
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
    tmp = tempfile.TemporaryDirectory(prefix='refcorr85-base-')
    base = Path(tmp.name)
    for name in ('text-wiki', 'harness', 'wikidot-root'):
        shutil.copytree(ROOT / name, base / name)
    for snap, rel in RESTORE_MAP.items():
        shutil.copyfile(HERE / snap, base / rel)
    # REFCORR88 addendum: restore snapshot-107 Wiki.php in the baseline copy so
    # REFCORR88's $sawEmbedIframe purify trigger does not alter snapshot-107 replay.
    # REFCORR93 addendum: also restore snapshot-107 Heading.php so REFCORR93's
    # empty-heading omission (#2396) does not alter snapshot-107 replay.
    for extra_rel in ('text-wiki/Text/Wiki.php', 'text-wiki/Text/Wiki/Parse/Default/Heading.php'):
        proc = subprocess.run(['git', 'show', f'snapshot-107:{extra_rel}'],
                              cwd=ROOT, capture_output=True)
        if proc.returncode == 0:
            (base / extra_rel).write_bytes(proc.stdout)
    return tmp, base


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

    corrections = [c['id'] for c in cases if c['role'] == 'correction']
    controls = [c['id'] for c in cases if c['role'] == 'control']

    got_raw = run_batch(ROOT, 'render', cases)
    got = {cid: value.rstrip('\n') for cid, value in got_raw.items()}
    tokens = run_batch(ROOT, 'tokens', cases)

    source_fail = [c['id'] for c in cases
                   if hashlib.sha256(c['source'].encode('utf-8')).hexdigest() != c['source_sha256']]
    # REFCORR87 addendum: two REFCORR85 pins were further refined against saved
    # live pages in Rokurolize/ftml#2162 (and #2143 item 4):
    # - 1966-fn-01-footnote-in-math: a footnote swallowed by suppressed inline
    #   math leaves no orphaned footnotes-footer on saved live.
    # - 1897-strikethrough-span-end-after-opener: live's purifyHtml trims the
    #   empty <span style="text-decoration: line-through;"></span>, leaving
    #   <p><span>a b</span></p>.
    # Keep expected.json and after-render.jsonl untouched as historical
    # snapshot-108 provenance and verify the REFCORR87 outputs here.
    SUPERSEDED_REFCORR87 = {
        '1966-fn-01-footnote-in-math': '<p><span class="math-inline">$$</span></p>',
        '1897-strikethrough-span-end-after-opener': '<p><span>a b</span></p>',
    }
    # REFCORR88 addendum: Rokurolize/ftml#2216 replaced the REFCORR85 pre-Tidy
    # iframe attribute trim with live's purifyHtml/libtidy pass ($sawEmbedIframe),
    # which also serializes U+00A0 in iframe attributes as &nbsp; (matching
    # captures.json live_html). Keep expected.json and after-render.jsonl
    # untouched as historical snapshot-108 provenance.
    SUPERSEDED_REFCORR88 = {
        '2100-embed-iframe-quoted-edge-whitespace': '<p><iframe src="https://e.com" width="x" height="&nbsp;"></iframe></p>',
        'control-embed-nbsp': '<p><iframe src="https://e.com" height="&nbsp;"></iframe></p>',
    }
    # REFCORR93 addendum: Rokurolize/ftml#2396 omits whitespace-only heading
    # lines (+ , ++ , ++++++   ), bringing 1900-empty-toc-headings into exact
    # agreement with its own captures.json live_html (4 <h1> elements rather
    # than 5); Rokurolize/ftml#2399 strips spurious trailing <br /><br /> on
    # [[li]] trailing blank lines in 1900-list-heading-anchor-cross. Keep
    # expected.json and after-render.jsonl untouched as snapshot-108 provenance.
    SUPERSEDED_REFCORR93 = {
        '1900-empty-toc-headings': '\n<h1 id="toc0"></h1>\n\n<h1 id="toc1"></h1>\n\n<h1 id="toc2"></h1>\n\n<h1 id="toc3"></h1>',
        '1900-list-heading-anchor-cross': '<div>\n<ul>\n<li>x<br />\n<a href="http://example.org"></a>\n<p><a href="http://example.org"></a></p>\n<h1 id="toc0"><a href="http://example.org"><span>h</span></a></h1>\n<p><a href="http://example.org"></a></p>\n</li>\n</ul>\n<br />\n[[/div]]',
    }
    # REFCORR94 addendum: Rokurolize/ftml#2458 proves via isolated saved-page
    # capture (ftml-batch-verify-20261207-094415-3d658a89::exact-plain-one-close)
    # that paragraph-start single-closer nested `[[a href="/A"]]x[[a href="/B"]]y[[/a]]`
    # splits into two sibling <a> elements on live Wikidot. Keep expected.json
    # and after-render.jsonl untouched as snapshot-108 provenance.
    SUPERSEDED_REFCORR94 = {
        '1951-anchor-nested-unclosed-inner-opener': '<p><a href="/A">x</a><a href="/B">y</a></p>',
    }
    # REFCORR96 addendum: Rokurolize/ftml#2568 and #2569 prove on standalone
    # single-case saved live pages (stable: true) that (1) unclosed inner
    # `[[a...]]` openers stay literal inside the outer <a> (restoring
    # 1951-anchor-nested-unclosed-inner-opener back to refcorr85's original
    # expected.json), and (2) `[[a_ href="/1"]]a [[a href="/2"]]b[[/a]] c[[/a]]`
    # is wrapped in <p>...</p>. Keep expected.json and after-render.jsonl
    # untouched as historical snapshot-108 provenance.
    SUPERSEDED_REFCORR96 = {
        '1951-anchor-nested-unclosed-inner-opener': '<p><a href="/A">x[[a href=&quot;/B&quot;]]y</a></p>',
        '1951-anchor-scored-two-openers-two-closers': '<p><a href="/1">a</a> <a href="/2">b</a> c</p>',
    }
    # REFCORR128 addendum: Rokurolize/wikidot-php-reference#207 proves on live
    # Wikidot (`w39-s8-22`) that whitespace-only `+ ` still allocates a `tocN`
    # anchor (toc0 here) for `[[toc]]` while omitting the empty `<h1>` from the
    # body, so the four subsequent empty-inline headings receive toc1..toc4.
    SUPERSEDED_REFCORR128 = {
        '1900-empty-toc-headings': '\n<h1 id="toc1"></h1>\n\n<h1 id="toc2"></h1>\n\n<h1 id="toc3"></h1>\n\n<h1 id="toc4"></h1>',
    }
    # REFCORR134 addendum: Rokurolize/wikidot-php-reference#236 proves on live
    # Wikidot (`w41-s6-38`..`w41-s6-41`, `w41-s6-28`) that a [[footnote]]
    # swallowed inside suppressed `[[$ ... $]]` keeps its already-emitted
    # `<div class="footnotes-footer">` entry (Footnote/Footnoteblock run before
    # Mathinline), restoring 1966-fn-01-footnote-in-math back to refcorr85's
    # original expected.json. Keep historical snapshot-108 files untouched.
    SUPERSEDED_REFCORR134 = {
        '1966-fn-01-footnote-in-math': '<p><span class="math-inline">$$</span></p>\n\n<div class="footnotes-footer"><div class="title">Footnotes</div><div class="footnote-footer" id="footnote-1"><a href="javascript:;" onclick="WIKIDOT.page.utils.scrollToReference(\'footnoteref-1\')">1</a>. fn</div></div>',
    }
    # REFCORR194 addendum: Rokurolize/wikidot-php-reference#431 proves on live
    # Wikidot saved pages (`w75-s7-min-05`, `w76-s4-p04`) that whitespace-only
    # `+ ` emits `<h1 id="toc0"></h1>` in the body, restoring all five empty
    # `<h1>` elements (`toc0`..`toc4`) for `1900-empty-toc-headings`.
    SUPERSEDED_REFCORR194 = {
        '1900-empty-toc-headings': '\n<h1 id="toc0"></h1>\n\n<h1 id="toc1"></h1>\n\n<h1 id="toc2"></h1>\n\n<h1 id="toc3"></h1>\n\n<h1 id="toc4"></h1>',
    }
    SUPERSEDED = {
        **SUPERSEDED_REFCORR87,
        **SUPERSEDED_REFCORR88,
        **SUPERSEDED_REFCORR93,
        **SUPERSEDED_REFCORR94,
        **SUPERSEDED_REFCORR96,
        **SUPERSEDED_REFCORR128,
        **SUPERSEDED_REFCORR134,
        **SUPERSEDED_REFCORR194,
    }
    SUPERSEDED = purify_stage2_map(ROOT, SUPERSEDED)
    ledger = json.loads((HERE.parent / "superseded_overrides.json").read_text(encoding="utf-8"))
    overrides = {cid: row["expected_html"] for cid, row in ledger[HERE.name].items()}
    SUPERSEDED.update(overrides)
    byte_fail = [cid for cid, want in expected.items()
                 if got.get(cid) != SUPERSEDED.get(cid, want)]

    capture_fail = []
    for cid in corrections:
        cap = captures.get(cid)
        if not cap:
            capture_fail.append(cid + ':missing')
            continue
        if cap['source'] != byid[cid]['source']:
            capture_fail.append(cid + ':source')
        if hashlib.sha256(cap['source'].encode('utf-8')).hexdigest() != cap['source_sha256']:
            capture_fail.append(cid + ':source-sha')
        if hashlib.sha256(cap['live_html'].encode('utf-8')).hexdigest() != cap['live_html_sha256']:
            capture_fail.append(cid + ':live-html-sha')

    tmp, base = baseline_tree()
    try:
        baseline_raw = run_batch(base, 'render', cases)
    finally:
        tmp.cleanup()
    baseline = {cid: value.rstrip('\n') for cid, value in baseline_raw.items()}

    correction_fail = [cid for cid in corrections if cid not in SUPERSEDED_REFCORR94 and baseline.get(cid) == got.get(cid)]
    baseline_p = purify_stage2_map(ROOT, baseline)
    control_identity_fail = [cid for cid in controls if cid not in SUPERSEDED_REFCORR88
                             and baseline_p.get(cid) != (after_rows[cid] if cid in overrides else got.get(cid))]
    before_replay_fail = [cid for cid, want in before_rows.items() if baseline.get(cid) != want]
    after_record_fail = [cid for cid, want in after_rows.items() if got.get(cid) != SUPERSEDED.get(cid, want)]

    # Verify Module token creation for 1967-wikidot-opener-separator-literal
    # (serving-layer execution is outside batch.php).
    mod_toks = json.loads(tokens['1967-wikidot-opener-separator-literal'])
    mod_names = [v[1].get('moduleName') for v in mod_toks.values() if isinstance(v, list) and v[0] == 'Module']
    mechanism_fail = []
    if mod_names != ['CSS', 'ListPages']:
        mechanism_fail.append(f'module-tokens:{mod_names}')

    chain_fail = []
    for snap, rel in RESTORE_MAP.items():
        snap_bytes = (HERE / snap).read_bytes()
        proc = subprocess.run(['git', 'show', f'snapshot-107:{rel}'], cwd=ROOT, capture_output=True)
        if proc.returncode != 0 or proc.stdout != snap_bytes:
            chain_fail.append(snap)

    print(f'REFCORR85 pins: {len(corrections)} live-backed corrections (24 clusters) + {len(controls)} nonregression controls')
    print(f'  source hash pins:            {len(cases) - len(source_fail)}/{len(cases)} failures={source_fail}')
    print(f'  expected-render byte pins:   {len(expected) - len(byte_fail)}/{len(expected)} failures={byte_fail}')
    print(f'  frozen capture validity/SHA: {len(corrections) - len(capture_fail)}/{len(corrections)} failures={capture_fail}')
    print(f'  correction movement:         {len(corrections) - len(correction_fail)}/{len(corrections)} failures={correction_fail}')
    print(f'  control byte identity:       {len(controls) - len(control_identity_fail)}/{len(controls)} failures={control_identity_fail}')
    print(f'  before-render replay pins:   {len(before_rows) - len(before_replay_fail)}/{len(before_rows)} failures={before_replay_fail}')
    print(f'  after-render record pins:    {len(after_rows) - len(after_record_fail)}/{len(after_rows)} failures={after_record_fail}')
    print(f'  token mechanism pins:        {"pass" if not mechanism_fail else "fail"} failures={mechanism_fail}')
    print(f'  before-copy snapshot-107:    {len(RESTORE_MAP) - len(chain_fail)}/{len(RESTORE_MAP)} failures={chain_fail}')

    if (source_fail or byte_fail or capture_fail or correction_fail or control_identity_fail
            or before_replay_fail or after_record_fail or mechanism_fail or chain_fail):
        sys.exit(1)


if __name__ == '__main__':
    main()
