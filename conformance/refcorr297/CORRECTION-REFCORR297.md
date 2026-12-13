# CORRECTION-REFCORR297 (#859)

- **Issue**: #859 (`Blockquote.php` / `Anchor.php` — scored `[[a_]]` after `||` pipe table in `>`/`>>` blockquote)
- **Date**: 2026-12-13
- **Account / Site**: Account B on `https://sandbox-for-codex.wikidot.com`
- **Slugs**: `w179-rc297-01` .. `w179-rc297-12` (12 cases, `12/12 saved_source_matches=True`)
- **Method**: Authenticated AMC `list/ListPagesModule` (`separate="yes"`, `%%content%%`) + `PageEditModule` textarea verification

## Root Cause & Fix
- `Anchor` runs before `Blockquote` in `Text/Wiki.php`, whereas `Span` runs after `Blockquote` and before `Table`.
- When a `||` pipe-table line inside a `>` or `>>` blockquote is followed by scored `[[a_ ...]]...[[/a]]` (directly, after blank `>` lines, or after a scored `[[span_]]` line), live Wikidot strips the trailing newline after `[[/a]]` just like `[[span_]]`:
  1. `Blockquote.php` now omits the intervening newline before `<Blockquote:end>` (both at EOF and on `>>` -> `>` depth step-back) when the closing line is a `||` pipe-table line ending in a scored `<Anchor:end>` token, allowing `Table.php` to swallow `<Blockquote:end>` verbatim as on live Wikidot.
  2. `Blockquote.php` now joins a same-depth continuation line onto a preceding `||` pipe-table line ending in a scored `<Anchor:end>` with `bq_scored_join`, before `Table.php` runs (`rc297-07`).
  3. `Anchor.php` no longer consumes a `

` blank line exiting a `>` blockquote after a `> ||` pipe-table + `> [[a_]]` sequence, preserving post-blockquote paragraphs (`rc297-08`).
