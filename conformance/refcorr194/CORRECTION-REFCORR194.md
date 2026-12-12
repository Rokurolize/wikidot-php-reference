# CORRECTION-REFCORR194: Wave 76 Slot 4 live-parity fixes (#431, #437, #440)

REFCORR194 resolves three live-verified divergences filed from Wave 75 fuzzing against `sandbox-for-codex.wikidot.com` (`Rokurolize/wikidot-php-reference#431`, `#437`, and `#440`), based on `origin/main` (`cad0b4ed8922f979b3ac37733ec0fbc1951ac82f`). All 16 cases (6 corrections, 6 variations, and 4 negative controls) were live-verified on `https://sandbox-for-codex.wikidot.com` using Account C (`w76-s4-*` holder pages) via authenticated saved-page GET `#page-content`.

## Summary of fixes

- `#431` (`text-wiki/Text/Wiki/Parse/Default/Heading.php`): Removed the early `if ($text === '')` return so whitespace-only heading lines (`+ `, `+* `) emit their normal `Heading` start/end token pair. `Tighten::suppressInvisibleOnlyContainers()` already marks empty numbered headings with `'empty' => true` (rendering `<hN id="tocN"></hN>` in the body and `<a href="#tocN"></a>` in `[[toc]]`) while removing empty unnumbered `+* ` headings cleanly without consuming `tocN`.
- `#437` (`text-wiki/Text/Wiki/Parse/Default/Div.php`): Assigned `'type' => 'start_vanished'` to vanished scored `[[div_]]` start tokens (while keeping `'type' => 'end'` and `'scored' => true` on the end token so `Paragraph.php` still preserves bare-run suppression and `Render/Xhtml/Div.php` still returns `''`). This prevents `Text_Wiki::render()` from treating the zero-output vanished scored div as a measured block boundary and inserting a spurious `\n` (folded to a space by Stage 2 Tidy) between preceding bare inline text (`]` or `foo`) and following text.
- `#440` (`text-wiki/Text/Wiki/Parse/Default/Footnoteblock.php`): Added `isBlankLineCollapsedByScoredInline()` and `endsWithClosedScoredTag()` so `Footnoteblock::process()` skips inserting a `Footnoteitem` `parabreak` token (without setting `$marked = true`) at any `\n[ ]*\n` blank line immediately following the closer of a scored `[[span_...]]...[[/span]]` / `[[a_...]]...[[/a]]` or immediately preceding a closed scored `[[span_...]]` / `[[a_...]]` opener. `Span` and `Anchor` can then collapse the blank line inline while any subsequent real blank line still receives `parabreak` and unscored `[[span]]` / `[[a]]` blank lines stay unchanged.

## Reconciled older verifiers

- `conformance/refcorr37/verify_refcorr37.py`: Removed the REFCORR93 workaround for `PROBE-DEGENERATE`, restoring its original `expected.json` and `captures.json` pins (`<h1 id="toc0"></h1>` and `<h2 id="toc1"></h2>`).
- `conformance/refcorr85/verify_refcorr85.py`: Added non-destructive `SUPERSEDED_REFCORR194` restoring `1900-empty-toc-headings` to five empty `<h1>` elements (`toc0`..`toc4`).
- `conformance/refcorr93/verify_refcorr93.py`: Added non-destructive `SUPERSEDED_REFCORR194` for `i2396-empty-h2` and `i2396-empty-h6` without modifying historical `expected.json`, `captures.json`, or `after-render.jsonl`.
- `conformance/refcorr106/verify_refcorr106_stage2_url_heading.py`: Reconciled `c08_guard_cluster8_empty_heading` (`before\n+ \nafter` emits `<h1 id="toc0"></h1>`, live-verified on `w76-s4-c04`).
- `conformance/refcorr106/verify_refcorr106_tidy58_whitespace.py`: Reconciled `empty-headings-concat` to `toc0`..`toc4`.
- `conformance/refcorr112/verify_refcorr112_block_boundary_tabview.py`: Reconciled `ak001_divwrap_control` (`[[div class="case-ak-001"]]\n+ \n _\n[[/div]]` emits `<h1 id="toc0"></h1>`, live-verified on `w76-s4-c05`).
- `conformance/refcorr128/verify_refcorr128.py`: Added non-destructive `superseded_refcorr194` addendum for `i207-empty-heading-toc`, `i207-empty-h2-shifts-toc`, and `i207-ctrl-empty-h2-alone` without modifying `expected.json` or `after-render.jsonl`.
