# REFCORR292 — Tableadv Nested Extra-Closer Blank Lines & Stray Row-in-Cell Foster-Parenting (#840, #841)

## Root Causes & Fixes

1. **`#840` (`text-wiki/Text/Wiki/Parse/Default/Tableadv.php` — `maskParsedNestedTables()`)**:
   - Replaced `ltrim($tailText, "\n")` with `substr($tailText, 1)` when stripping the leading newline immediately after an exposed stray `[[/cell]]`/`[[/hcell]]` closer inside a nested `[[table]]` row.
   - Single-newline `[[/cell]]\n[[/cell]]` (`#838`) continues to foster-parent without a spurious `<br />`, while blank-line `[[/cell]]\n\n[[/cell]]` (and multi-newline / `[[hcell]]` / triple-closer variants) preserves the remaining newline(s) as `<br />\n[[/cell]]` before the inner `<table>`.

2. **`#841` (`text-wiki/Text/Wiki/Internal/TableadvHelper.php` & `text-wiki/Text/Wiki/Parse/Default/Tableadv.php`)**:
   - Extended `TableadvHelper::isTrailingContainerAndCellRowClosers()` to accept arbitrary trailing text (without `[[table]]`, `[[/table]]`, `[[row]]`, or `[[/collapsible]]`) before a final `[[/(?:cell|hcell)]]\s*[[/row]]`, matching live Wikidot when a stray `[[row]][[cell]]...[[/cell]][[/row]]` inside an outer cell closes the non-greedy row/cell regexes early.
   - In `Tableadv::process()`, when `$this->nestedDepth > 0` and `$gap` contains leading text before `[[/(?:h)?cell]]\s*[[/row]]`, split the leading text into `$rowsOut` (foster-parented before the inner `<table>`) and emit the trailing `[[/(?:h)?cell]]\s*[[/row]]` via `$innerCloseTail` so it follows `</table>` inside the outer cell.
   - Allowed optional whitespace (`\s*`) between `[[/(?:h)?cell]]` and `[[/row]]` in `maskParsedNestedTables()`, post-table residual placement, and `frameNestedTableCellText()` so `OuterAfter<br />\n[[/cell]]<br />\n[[/row]]` remains bare inside the outer `<td>` without `<p>` wrapping.

## Live Verification

- **Site**: `https://sandbox-for-codex.wikidot.com` (Account C, slugs `w164-rc292-01`..`w164-rc292-12`)
- **Cases**: 12/12 `saved_source_matches=True`, 12/12 normalized live-HTML parity PASS (`rc292-01`..`rc292-05` for `#840`, `rc292-06`..`rc292-12` for `#841` + controls)
