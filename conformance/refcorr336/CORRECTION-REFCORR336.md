# REFCORR336 — Live Hypothesis Check & Heuristic Generalization

Live-captured on `https://sandbox-for-codex.wikidot.com` (`refcorr336-01`..`refcorr336-06`, `6/6 saved_source_matches=True`, authenticated AMC `list/ListPagesModule` with `separate="yes"` and `%%content%%`, single-threaded with `>=12s` pacing).

## Generalizations
1. **`ExplicitListParser.php` (`refcorr336-01`, `refcorr336-02`)**: Replaced the overfitted `list_type === 'ol' && strpos($lineLead, '##') !== false` check with a general inline-markup lead check (`**`, `//`, `__`, `--`, `##`, `{{`, `^^`, `,,`) for both `[[ol]]` and `[[ul]]` when `!$scored && !$hasSpaceBefore`.
2. **`Tableadv.php` + `TableadvHelper.php` (`refcorr336-03`, `refcorr336-04`)**: Generalized `$outerRegex` from `?` to `*`, extended `TableadvHelper::scanBlock()` to carry one trailing `[[/cell]][[/row]][[/table]]` when a nested table body contains `[[/row]]<stray>[[/table]]`, allowed pure `[[/cell]][[/row]]` trailing gaps in nested tables to emit as `$innerCloseTail`, and scoped `maskParsedNestedTables()`'s tail-absorption to `$this->nestedDepth === 0` so 3-deep+ nested tables with stray inter-row text foster-parent `stray[[/table]]` inside the middle cell and trail `[[/cell]][[/row]]` in the outer cell.
3. **`Anchorlink.php` (`refcorr336-05`)**: Removed the dead `$atBlockStart` / `$closeCount === 1` / `$consumedText === ''` split gate (`$splitCount = $closeCount`) that had only existed to preserve REFCORR94's cross-contaminated batch-page pin `i2458-anchor-three-deep-midline`.
4. **`Newline` / `Divalign` / `Span` / `Size` seam (`refcorr336-06`)**: Confirmed exact parity with live Wikidot as-is.
