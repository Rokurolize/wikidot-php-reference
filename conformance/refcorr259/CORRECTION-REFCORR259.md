# REFCORR259: Paragraph & ExplicitListParser live-parity fixes (#705, #706, #707)

## Scope

This round resolves three live-backed divergences discovered by Wave 114 Fuzzer #112b against `origin/main` (`7f784b5f492580683e5a3112b12baff1d13ef415`), verified with 18 saved-page captures (`w114-rc259-01`..`w114-rc259-18`, Account A, `saved_source_matches=True`, authenticated AMC `list/ListPagesModule` with `separate="yes"` and `%%content%%`).

## Fixes

- **#705 (`text-wiki/Text/Wiki/Parse/Default/Paragraph.php`)**: Added `List` (`explicit_list_start`) to `$bareFollowingBlocks` in `collectScopedScoredAnchors()`, and kept a scored `[[a_ ...]]...[[/a]]` run bare in `process()` when `Anchor` collapsed the blank line before an immediately following `explicit_list_start` with no trailing text after `explicit_list_end` (covering `[[ul]]`, `[[ol]]`, `[[ul_]]`, inline lead text, and `[[div]]` wrappers while preserving `<p>` for unscored `[[a]]`).
- **#706 (`text-wiki/Text/Wiki/Internal/ExplicitListParser.php`)**: Hardened `isInsideOpenTableCell()` to require an enclosing `[[table]]...[[/table]]` pair and a `[[/row]]` closer with no stray non-row text between `[[/row]]` and `[[/table]]`, preventing cell-mode `<br />` emission when `Tableadv` rejects an invalid or unclosed `[[table]]`.
- **#707 (`text-wiki/Text/Wiki/Internal/ExplicitListParser.php`)**: Extended loose-tail blank-line preservation (`$hasLooseTailBlank` and `loose_tail_blank_line`) to scored `[[ul_]]`/`[[ol_]]` lists so a blank-line `[[li]]` followed by loose text containing a blank line (such as literal `[[li_]]...[[/li]]`) preserves the inner `<p>` split and keeps the trailing loose segment bare at EOF list close.
