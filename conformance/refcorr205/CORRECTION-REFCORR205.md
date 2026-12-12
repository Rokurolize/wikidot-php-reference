# REFCORR205 — Wave 84 Slot 1 Fixes for Issues #477 and #479

## Summary

This conformance round records and verifies two live-parity fixes against `sandbox-for-codex.wikidot.com` (base commit `ccde3f8a4d2d72b28c2a913b61b45e56d9d0fba0`):

- **Issue #477 (`text-wiki/Text/Wiki/Parse/Default/Newline.php`)**: When an inline scope (`[[size]]`/`[[span]]`) with ordinary text before `[[=]]` is NOT preceded by a block end (`!$scopeAfterBlockEnd`), `Paragraph` wraps the opening text in `<p>` and emits an orphan `</p>` inside `<div style="text-align: center;">`, which Stage 2 `libtidy` already converts into two `<br />` elements. Previously `$divalignLeadingBreaks` only suppressed extra `<br />` tokens when `$scopeOpenedInsideContainer && $hasOrdinaryText`, causing top-level `[[size]]Start\n[[=]]\nMiddle[[/size]]\n[[/=]]` to emit four `<br />` elements locally instead of two. Extending the suppression condition to `(!$scopeAfterBlockEnd || $scopeOpenedInsideContainer) && $hasOrdinaryText` preserves the REFCORR48 `L-C` (`$scopeAfterBlockEnd = true`) behavior while matching live byte-for-byte on top-level scopes.
- **Issue #479 (`text-wiki/Text/Wiki/Internal/TableadvHelper.php`)**: When an unclosed nested `[[table]]` sits inside `[[collapsible]]`, `[[tabview]]`/`[[tab]]`, or `[[=]]` (`Divalign`) within an outer `[[cell]]`/`[[hcell]]`, the non-greedy row/cell regexes close on the inner `[[/cell]][[/row]]` and leave the container end token(s) plus outer `[[/cell]]`/`[[/hcell]]`, optional trailing sibling cells, and `[[/row]]` in the table trailing gap. Extending `TableadvHelper::isTrailingContainerAndCellRowClosers()` to recognize `Collapsible` (`end`), `Divalign` (`end`), and `Tabview` (`end`/`tabEnd`) tokens alongside `Div`/`Span`/`Anchor`, as well as optional trailing sibling `[[cell]]`/`[[hcell]]` blocks before `[[/row]]`, matches live Wikidot's table parsing and Stage 2 foster-parenting.

## Verification

- All 14 cases (`rc205-01` through `rc205-14`) were saved to `sandbox-for-codex.wikidot.com` (`w84-s1-01` through `w84-s1-14`), verified via saved `page.source.wiki_text`, and captured via authenticated AMC `list/ListPagesModule` `%%content%%`.
- 14/14 cases match live (13/14 byte-exact; `rc205-10` byte-exact after standard Tabview random-ID and CloudFront CDN path normalization).
- Offline verification: `python3 conformance/refcorr205/verify_refcorr205.py`.
