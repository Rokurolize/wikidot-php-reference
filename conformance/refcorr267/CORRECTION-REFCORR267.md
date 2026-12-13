# REFCORR267: Live-Parity Fixes for Issues #729–#734 (`Tableadv.php` & `ExplicitListParser.php`)

- **Date**: 2026-12-13
- **Issues**: `#729`, `#730`, `#731`, `#732`, `#733`, `#734`
- **Live Sandbox**: `https://sandbox-for-codex.wikidot.com` (Account A, slugs `w121-fix729-01`..`w121-fix729-18`, `saved_source_matches=True`, 18/18 live-verified via authenticated AMC `list/ListPagesModule` with `separate="yes"` and `%%content%%`).

## Summary of Fixes

1. **`#729` (`Tableadv.php`)**: Generalized the REFCORR264 `#720` trailing `[[/table]]` + `[[/cell]][[/row]]` foster-parenting guard to allow intervening stray text or `Span:end`/`Div:end` tokens between `[[/table]]` and `[[/cell]]`/`[[/hcell]][[/row]]`, and extended `rejectOuterOrFallback()` so a rejected outer opener (e.g. `[[table_]][[row_]][[cell_]]`) retries pairing an inner `[[table]]` with the outer `[[/table]]`.
2. **`#730` (`Tableadv.php`)**: Masked already-parsed nested `<Tableadv:start>...<Tableadv:end>` spans (and their trailing nested `[[/cell]][[/row]]` tails) before outer `$rowRe`/`$cellRe` matching, and split nested (`$nestedDepth > 0`) foster-parenting gaps at `[[/table]]` so `stray[[/table]]` foster-parents before the inner `<table>` while `[[/cell]][[/row]]` follows the inner `</table>` inside the outer `<td>`.
3. **`#731` (`ExplicitListParser.php`)**: Narrowed the REFCORR264 `#722` root `loose_tail_blank_line` guard to exclude open table cells (`in_table_cell`) and require an immediate container closer (`Div:end`, `Note:end`, `Collapsible:end`, or `Span:end`) after `[[/ul]]`/`[[/ol]]`, so table cells and containers with trailing prose before their closer keep `<p>loose2</p>`.
4. **`#732` (`ExplicitListParser.php`)**: Enabled `loose_tail_blank_line` and `$preserveLastBlank` for scored `[[ol_]]`/`[[ul_]]` inside scored `[[span_]]` (`$liOpenScoredSpan`), emitting `<br /><br />` + blank-line split in `formatLiChunk()` and rebuilding at root close before `Span:end`.
5. **`#733` (`ExplicitListParser.php`)**: Preserved the blank-line separator before the final item segment in unscored `[[ol]]`/`[[ul]]` inside `[[div]]` when `$hasLooseTailBlank` is true (`$unscoredDivLooseTail`), so `b<br />\nloose1` stays in one `<p>` instead of closing `<p>b<br /></p>` early.
6. **`#734` (`ExplicitListParser.php`)**: Wrapped leading depth-1 intervening text (e.g. `> mid`) between `> [[/li]]` and the depth-0 `[[/ol]]`/`[[/ul]]` closer's `Blockquote:end` in `Paragraph:start...Paragraph:end` so it renders as `<p>mid</p>` inside the outer `<blockquote>`.
