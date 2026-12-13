# REFCORR274 — Tableadv & ExplicitListParser Live-Parity Fixes (#763–#767)

Live-verified on Account A (`https://sandbox-for-codex.wikidot.com`, slugs `w131-fix763-01`..`w131-fix763-19`, 19/19 `saved_source_matches=True`) on 2026-12-13.

## Fixes Covered
- **#763 (`Tableadv.php`)**: Added `frameNestedTableCellText()` after `extendCrossedTableClosers()` so adjacent inline text immediately before a nested `Tableadv:start` or immediately after a nested `Tableadv:end` inside an outer `Tableadv` cell (excluding trailing `[[/cell]][[/row]]` residuals, and clearing `scored_anchors` on trailing scored `[[a_]]`) is framed with `\n\n` and wrapped in `<p>...</p>` by `Paragraph`.
- **#764 (`ExplicitListParser.php`)**: When an unscored `[[ul]]`/`[[ol]]` with a blank-line tail closes immediately before `\n<Anchor:end>`, consume the single trailing newline so no spurious `<br />` emits after `</ul>`/`</ol>`.
- **#765 (`ExplicitListParser.php`)**: Extended unscored `[[span]]` blank-line tail handling to block containers (`[[div]]`, `[[collapsible]]`, `[[table]][[cell]]`), consuming the trailing newline before `<Span:end>` in all containers and wrapping the leading `<Span:start>\n` in `<p><span><br /></span></p>` outside `<td>`.
- **#766 (`ExplicitListParser.php`)**: In a scored `[[ul_]]`/`[[ol_]]` with no valid `[[li]]`, preserve the blank line after literal `[[/li]]` when the preceding chunk contains a `[[table]]...[[/table]]` or a `Break` token followed by another block after list close.
- **#767 (`ExplicitListParser.php`)**: Scoped `$crossedTableClose` to `in_table_cell` (so self-contained `[[table]]...[[/table]]` inside `[[li]]` inside `[[tabview]][[tab]]` does not prematurely emit `</li>`), and preserved the `\n\n` boundary after `explicit_item_end` when a `[[li]]` ending with a self-contained `[[table]]...[[/table]]` has a blank-line tail inside `[[div]]`/`[[tabview]][[tab]]`.
