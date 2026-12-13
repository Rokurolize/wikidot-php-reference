# REFCORR278: Tableadv & ExplicitListParser Live-Parity Fixes (#777–#782)

Live-verified on `https://sandbox-for-codex.wikidot.com` (Account A, `w135-fix777-01`..`w135-fix777-20`, 20/20 `saved_source_matches=true`) on 2026-12-13.

## Issues Closed

- **#777** (`rc278-01`..`rc278-03`, `Tableadv.php`): Pre- and post-nested-table scored `[[a_]]` and `[[span_]]` segments inside outer `[[cell]]`/`[[hcell]]` wrap in `<p>...</p>` on live Wikidot (while standalone `[[span_]]` without a nested table stays bare). `prepareFramedCellText()` now clears `scored_anchors` on both pre- and post-table spans and clears `scored` on framed `Span` start/end tokens.
- **#778** (`rc278-04`..`rc278-06`, `Tableadv.php`): When a cell body crosses a stray `[[/table]]` and pairs with a mismatched closer tag (`[[cell]]` vs `[[/hcell]]` or vice versa), preserve the cell's own opener tag (`$cell[1][0]`) for header-ness while leaving non-`[[/table]]` crossed-cell pairs unchanged.
- **#779** (`rc278-07`..`rc278-08`, `ExplicitListParser.php`): In scored `[[ul_]]`/`[[ol_]]` with no valid `[[li]]` and a `Break` (` _\n`), anchor the post-closer lookahead to the current list's closer and do not preserve the blank line before `Heading` or `Horiz`.
- **#780** (`rc278-09`..`rc278-10`, `ExplicitListParser.php`): When `[[/ul]]`/`[[/ol]]` closes after an unmatched `Div:end` inside `[[li]]`, consume the single trailing newline before literal `[[/div]]` so no spurious `<br />` emits.
- **#781** (`rc278-11`..`rc278-15`, `ExplicitListParser.php`): Generalize trailing-newline suppression before `<Span:end>` (unscored `[[ul]]`/`[[ol]]` inside unscored `[[span]]`, with or without blank-line tail) and `<Anchor:end>` (outside blockquotes, scored or unscored, at root or inside `[[div]]`), and drop the leading newline after `<Anchor:start>` for scored `[[ul_]]`/`[[ol_]]`.
- **#782** (`rc278-16`..`rc278-20`, `ExplicitListParser.php`): Match Wikidot's explicit-list opener whitespace grammar (`[[ul  ]]`, `[[ol  ]]`, `[[li  ]]`, `[[ul_  ]]`, `[[ol_  ]]`, `[[ul\t]]`, `[[li\t]]`, `[[ul \n]]` parse as openers, while single-space `[[ul ]]`, `[[ul_ ]]`, and `[[li_  ]]` stay literal).
