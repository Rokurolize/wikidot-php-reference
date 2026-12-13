# REFCORR269 — Tableadv & ExplicitListParser Follow-Up Live-Parity Fixes (#741, #742)

## Issues Fixed
- **#741 (`text-wiki/Text/Wiki/Parse/Default/Tableadv.php`)**: Nested `[[table]]...stray[[/table]]` inside an outer `[[cell]]`/`[[hcell]]` that already contains a blank line (`\n\n`, either from a rejected `[[table_]]` prefix or authored paragraphs) no longer appends a trailing `\n\n` after the masked nested-table `[[/cell]][[/row]]` (or `[[/hcell]][[/row]]`) residual, and keeps any post-table text (`after`) before that trailing residual without wrapping in `<p>`. Also extends outer matches when no rejected `[[table_]]` opener balances `(?R)` across two trailing `[[/cell]][[/row]][[/table]]` closers.
- **#742 (`text-wiki/Text/Wiki/Internal/ExplicitListParser.php`)**: Generalized `$unscoredDivLooseTail` beyond `in_div` (`[[div]]`) to also cover `in_container` (`[[note]]`, `[[collapsible]]`, `[[table]][[row]][[cell]]`) and `in_divalign` (`[[=]]`, `[[<]]`, `[[>]]`, `[[==]]`), so unscored `[[ol]]`/`[[ul]]` with `loose_tail_blank_line` merges `<p>b<br />\nloose1</p>` instead of prematurely closing `<p>b<br /></p>` before `loose1`.

## Live-Verification Provenance
- **Account**: Account A (`https://sandbox-for-codex.wikidot.com`, slugs `w124-fix741-01`..`w124-fix741-16`)
- **Method**: Authenticated AMC `list/ListPagesModule` (`separate="yes"`, `%%content%%`) + `PageEditModule` textarea verification (`16/16 saved_source_matches=True`)
- **Date**: 2026-12-13
- **Cases**: 16 (`rc269-01`..`rc269-06` for `#741`, `rc269-07`..`rc269-16` for `#742` + controls)
