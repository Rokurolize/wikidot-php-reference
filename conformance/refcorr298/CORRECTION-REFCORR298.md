# REFCORR298 — Blockquote + Pipe Table + Scored `[[a_]]` Follow-Ups (`#861`, `#862`, `#863`)

## Root Causes & Fixes

1. **`#861` (`Blockquote.php`, `Anchor.php`)**:
   - **Depth-up (`>> deeper`)**: `Blockquote::process()` emitted an unconditional `\n` before a nested `<Blockquote:start>` when stepping up depth (`while (count($stack) < $level)`). When the preceding line is a `||` pipe-table line ending in a scored `<Anchor:end>`, omitting that newline places `<Blockquote:start>` on the pipe-table line so `Table` swallows it (matching `[[span_]]` and live Wikidot).
   - **Trailing blank `>`**: `Anchor.php`'s `$nextIsBlock` required a space after `>+`, consuming `\n` before a bare `>` line (`>+(?: |\n|\z)` fixes it) and missing `bq_scored_join` across a single blank `>` line after `> ||` (`rc298-04`).
   - **`[[span_]]` + inline `[[div_]]...[[/div]]` + `[[a_]]` chain**: `Blockquote.php`'s `$prevIsBlock` treated single-line literal `[[div_]]d1[[/div]]` as a block opener, preventing scored `[[a_]]` from joining onto it (`rc298-06`), and the pipe-table scored-anchor swallow regexes only matched `\n[[span_...` without the line pulled onto `||` by `[[span_]]` (`rc298-05`).
2. **`#862` (`Anchor.php`)**:
   - Broadened the REFCORR297 `> ||` + scored `[[a_]]` exit guard from `/^\n\n/` to `/^\n(?!>)/` so a single-newline exit from a blockquote to plain text, `* item`, or `: term : def` does not pull the following block into the blockquote.
3. **`#863` (`Paragraph.php`)**:
   - In `Paragraph::collectScopedScoredAnchors()`, when `Table` swallowed a multiline scored `[[a_]]`'s start token on a pipe-table line, the orphaned `<Anchor:end>` was previously marked scoped (suppressing bare-line handling). Detecting `<Table:table_end>\n\n` immediately preceding the orphaned `<Anchor:end>` keeps the remaining line(s) bare (matching live Wikidot).

## Verification

- 16 live-verified cases (`w181-rc298-01` through `w181-rc298-16`) captured on `https://sandbox-for-codex.wikidot.com` (Account B, `saved_source_matches=True`).
- `python3 conformance/refcorr298/verify_refcorr298.py`: 16/16 PASS.
