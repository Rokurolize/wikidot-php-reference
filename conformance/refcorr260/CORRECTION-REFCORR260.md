# REFCORR260 — Live-Parity Corrections for Issues #710 and #711

- **Date**: 2026-12-13
- **Issues**: `#710` (`Tableadv.php`), `#711` (`ExplicitListParser.php`)
- **Live Verification**: All 16 cases (`rc260-01`..`rc260-16`, slugs `w115-fix710-r95` and `w115-fix710-02`..`w115-fix710-16`) were live-captured on `https://sandbox-for-codex.wikidot.com` (Account A) via authenticated AMC `list/ListPagesModule` (`separate="yes"`, `%%content%%`) with `16/16` `saved_source_matches=True`.

## Fixes

1. **`Tableadv.php` (`#710`)**: Removed the stale `REFCORR95 (#2493)` `$unprefixedBqTail` workaround that parsed `> [[table]]` / `> [[row]]` / `> [[cell]]` followed by unprefixed `[[/row]]` / `[[/table]]` into a `<table>` inside `<blockquote>` alongside literal closers. Standalone live capture (`w115-fix710-r95`) proves live Wikidot rejects the table and keeps all tags literal (the original `REFCORR95` pin was contaminated by multi-case bundle bleed). Updated the stale standalone pins in `conformance/refcorr95` (`i2493-bq-tadv-unprefixed`) and `conformance/refcorr124` (`i190-ctrl-bq-outer-unprefixed-close`).
2. **`ExplicitListParser.php` (`#711`)**: Tracked `bq_closed_in_li` when `[[/li]]` closes outside an enclosing `Blockquote` (unmatched `Blockquote:end` inside the item body), and preserved a paragraph break before trailing prose after `[[/ul]]`/`[[/ol]]` (emitting `<p>after</p>` on single newline and `<p><br />\nafter</p>` on blank line) while keeping unprefixed-only `[[/ul]]` (`rc260-12`), EOF (`rc260-14`), and non-crossing controls (`rc260-15`, `rc260-16`) unchanged.
