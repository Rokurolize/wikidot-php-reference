# REFCORR272 — Tableadv & ExplicitListParser Live-Parity Fixes (#753–#758)

## Issues Fixed
- **#753 (`text-wiki/Text/Wiki/Parse/Default/Tableadv.php`)**: Omit the newline before a trailing `[[/cell]][[/row]]` residual when post-table cell content ends with a scored `Span` end token (`[[span_]]`) or a sibling nested `Tableadv` placeholder/end token, avoiding a spurious `<br />`.
- **#754 (`text-wiki/Text/Wiki/Parse/Default/Tableadv.php`)**: In `maskParsedNestedTables()`, keep a sibling `[[/cell]][[cell/hcell]]...[[/cell]][[/row]]` immediately following a nested table's `[[/cell]][[/row]]` tail literal inside cell 1 while closing the outer row/cell cleanly.
- **#755 (`text-wiki/Text/Wiki/Internal/ExplicitListParser.php`)**: Include `Tabview` (`tabStart`/`tabEnd`) in `in_container` and root `loose_tail_blank_line` container-end checks so both unscored `[[ol]]`/`[[ul]]` and scored `[[ol_]]`/`[[ul_]]` match live inside `[[tabview]][[tab]]`.
- **#756 (`text-wiki/Text/Wiki/Internal/ExplicitListParser.php`)**: Extend `loose_tail_blank_line` handling to unscored `[[ul]]`/`[[ol]]` inside `[[span]]` and `[[span_]]` (preserving `<p><span>b<br />\nloose1</span></p>`, keeping `<span>loose2</span>` bare inside `[[span_]]`, and framing `<p><span><br /></span></p>` cleanly around `[[span]]`).
- **#757 (`text-wiki/Text/Wiki/Internal/ExplicitListParser.php`)**: Increment the enclosing open `[[li]]`'s `li_depth` when a nested list contains an unclosed inner `[[li]]` and enough `[[/li]]` closers remain in the outer list scope, leaving the next outer `[[/li]]` and following `[[li]]` literal inside the single outer `<li>`.
- **#758 (`text-wiki/Text/Wiki/Internal/ExplicitListParser.php`)**: Clear `$wrapLast` for top-level unscored `[[ul]]`/`[[ol]]` with `li_leading_nl` and `loose_tail_blank_line`, and recognize nested `stray[[/table]]` cells followed by two `[[/cell]][[/row]][[/table]]` closers in `isInsideOpenTableCell()`.

## Live-Verification Provenance
- **Account**: Account A (`https://sandbox-for-codex.wikidot.com`, slugs `w127-fix753-01`..`w127-fix753-18`)
- **Method**: Authenticated AMC `list/ListPagesModule` (`separate="yes"`, `%%content%%`) + `PageEditModule` textarea verification (`18/18 saved_source_matches=True`)
- **Date**: 2026-12-13
- **Cases**: 18 (`rc272-01`..`rc272-18`, 3 cases per issue including controls)
