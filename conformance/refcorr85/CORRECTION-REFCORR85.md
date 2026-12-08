# CORRECTION-REFCORR85: 24-cluster live-audit corrections

REFCORR85 corrects the snapshot-107 PHP reference parser and renderer across all 24 priority-ranked clusters (62 confirmed live-contradicted `(c)` cases) from the offline `php-refcorr85-prep` dossier (`php-ref-bugs.json`). Zero live Wikidot network calls were made.

## Clusters Fixed (24 clusters / 62 cases)

1. `expr-control` (12 cases) — `Expr.php`, `Ifexpr.php`: restrict `#expr`/`#ifexpr` opener separator to `[ \t]+` and restrict `Expr::tokenize()` whitespace to space/tab/LF/CR (rejecting VT/FF as syntax errors).
2. `raw-noncharacter` (2 cases) — `Raw.php`: decode semicolon-terminated decimal/hex numeric entities directly in `wikidotDecodeRawEntityBody()` so `U+FDD0..U+FDEF` and `U+1FFFE` decode to UTF-8 and `U+FFFE`/`U+FFFF` map to U+FFFD.
3. `date-control` (1 case) — `Date.php`: drop FF-prefixed attribute tails while preserving VT attribute separators.
4. `explicit-list-case` (5 cases) — `List.php`: allow lowercase `[[ul]]`/`[[ol]]` to close cross-type (`[[/ol]]`/`[[/ul]]`), keep uppercase `[[UL]]`/`[[OL]]` unclosed across trailing prose, and omit `<p><br /></p>` EOF artifacts.
5. `anchor-nesting` (4 cases) — `Anchor.php`, `Paragraph.php`: pair nested `[[a...]]` openers left-to-right only when matching `[[/a]]` closers exist, leaving unclosed inner openers literal, and keep nested scored-anchor runs bare.
6. `center-ownership` (4 cases) — `Center.php`, `List.php`: preserve newline ownership for `[[li]] \n= ...` vs `[[li]]\n\n= ...`, preserve blank lines before `= ` after closed explicit lists, and keep trailing `[[/div]]` outside `Center` tokens.
7. `heading-empty` (2 cases) — `Tighten.php`, `Render/Xhtml/Heading.php`: suppress empty `<span></span>` wrappers on empty TOC headings and omit empty no-TOC headings without consuming `tocN` IDs.
8. `collapsible-heading` (1 case) — `Collapsible.php`: mark any `Heading end` token on the collapsible body's first line whose `Heading start` opened before `[[collapsible]]` as `collapsible_crossing`.
9. `blockquote-boundary` (2 cases) — `Paragraph.php`, `List.php`: skip `<p>` wrapping across `Blockquote end` when ` _` consumes the trailing newline, and emit trailing `Newline` after an explicit list ending at `Blockquote end`.
10. `raw-at-angle` (2 cases) — `Raw.php`: consume 4-`@` empty raw prefix for 5+ `@` runs before completable `@<...>@`, and discard `@@...@@` bodies containing a complete `@<...>@`.
11. `mathinline-suppression` (7 cases) — `Mathinline.php`: extend `$suppressRules` with `Break`, `Anchor`, `Equationreference`, `Bibcite`, `User`, `Button`, `Footnote`.
12. `embed-iframe` (2 cases) — `wikidot-root/conf/wikiparser/embed/default.php`, `Render/Xhtml/Embed.php`: disallow spaces around `=` in `anyiframe` and trim ASCII edge whitespace in quoted attribute values while preserving NBSP.
13. `iframe-normalization` (2 cases) — `Iframe.php`: normalize `\` to `/` in legacy iframe `src` and collapse/trim ASCII whitespace in legacy iframe attributes.
14. `file-whitespace` (6 cases) — `File.php`: collapse interior `[ \t]+` runs to one space in path and label.
15. `image-link-newline` (1 case) — `Image.php`: remove CR/LF `ltrim` on `link` so leading newlines trigger literal rejection.
16. `freelink-hash` (1 case) — `Freelink.php`: reject all leading-`#` triple-bracket freelink targets.
17. `tableadv-adjacent` (1 case) — `Tableadv.php`: keep first plain `[[table]]` literal when immediately followed by `[[table]]` with a zero-byte gap.
18. `module-separator` (1 case) — `Module.php`: accept `\s+` between `module` and module name.
19. `html-stored-url` (1 case) — `Html.php`, `Render/Xhtml/Html.php`, `harness/batch.php`: emit page-scoped `/<page>/html/<sha1(raw_text)>-<deterministic-token>` by default.
20. `url-expr-anchor` (1 case) — `Url.php`: remove `#expr`/`#ifexpr` exclusion in single-bracket described `#` anchor links.
21. `interwiki-rparen` (1 case) — `Interwiki.php`: allow `)` in interwiki target character class.
22. `freelink-abs-case` (1 case) — `Freelink.php`: preserve case on colon-bearing leading-slash absolute targets.
23. `strikethrough-span` (1 case) — `Strikethrough.php`: remove `$rejectSpanEnd` guard so `--` pairs across `[[/span]]` and libtidy collapses the empty strike span.
24. `mathinline-apostrophe` (1 case) — `Render/Xhtml/Mathinline.php`: leave ASCII apostrophe raw in inline math text.

## Superseded Older Verifiers

Updated with REFCORR85 addenda while keeping original historical provenance files intact:
- `conformance/refcorr27/verify_refcorr27.py` (`image-head-link-line-fold`)
- `conformance/refcorr32/verify_refcorr32.py` (`r32-freelink-categorized-case`)
- `conformance/refcorr46/expected.json` & `conformance/refcorr51/expected.json` (stored-html `src`)
- `conformance/formraw/verify_refcorr_next.py` (`a-syn-doubleat-outside`)
- `conformance/refcorr81/verify_refcorr81.py` (`control-doubleat-outside`)
- `conformance/refcorr83/verify_refcorr83.py` (snapshot-107 `Collapsible.php` chain check)

## Addendum (REFCORR87)

Two snapshot-108 pins in `conformance/refcorr85/` were subsequently superseded by saved-page live evidence recorded in `Rokurolize/ftml#2162` (and `#2143` item 4) and implemented in `conformance/refcorr87/`:

- `1966-fn-01-footnote-in-math`: saved live emits `<p><span class="math-inline">$$</span></p>` with no orphaned `<div class="footnotes-footer">` when a `[[footnote]]` is swallowed inside suppressed inline math.
- `1897-strikethrough-span-end-after-opener`: saved live's `purifyHtml` trims the empty `<span style="text-decoration: line-through;"></span>` in `[[span]]a --[[/span]]b--`, yielding `<p><span>a b</span></p>`.

Historical `expected.json` and `after-render.jsonl` remain untouched as snapshot-108 provenance; `verify_refcorr85.py` checks these two cases against the REFCORR87 expectations.

## Addendum (REFCORR88)

Two snapshot-108 embed-iframe pins (`2100-embed-iframe-quoted-edge-whitespace` and `control-embed-nbsp`) were superseded by saved-page live evidence in `Rokurolize/ftml#2216` (`conformance/refcorr88/`): generic `[[embed]]` `<iframe>` embeds now pass through live's `purifyHtml`/libtidy pipeline (`Wiki.php` `$sawEmbedIframe`) rather than pre-Tidy attribute trimming, which also serializes U+00A0 in `height` as `&nbsp;` (matching `captures.json` `live_html`). Historical `expected.json` and `after-render.jsonl` remain untouched; `verify_refcorr85.py` checks the REFCORR88 outputs and restores `snapshot-107` `Wiki.php` during baseline replay.
