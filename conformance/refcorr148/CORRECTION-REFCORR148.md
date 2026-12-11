# CORRECTION-REFCORR148: Wave 45 Slot 5 live-parity fix (#271)

REFCORR148 resolves the live-verified `Tableadv::process()` divergence filed from Wave 44 testing against `sandbox-for-codex.wikidot.com` (`Rokurolize/wikidot-php-reference#271`, witnesses `w44-s6-min-05` and `w44-s6-19`) and pins offline regression coverage across backtracking variations and non-regression controls. All verification ran 100% offline (`OFFLINE_LOCK=1 WIKIDOT_LIVE_DISABLED=1`) using the saved-page live HTML recorded in issue `#271`.

## Summary of fix

- `#271` (`text-wiki/Text/Wiki/Parse/Default/Tableadv.php`): Before emitting row/cell tokens, validate each matched `[[row]]...[[/row]]` block (at least one `[[cell]]`/`[[hcell]]`, empty leading text before the first cell, and either empty trailing text or an accepted blockquote/list-cell tail) and locate the last invalid row index.
  - When an invalid row precedes one or more valid rows and the `[[table ...]]` opener carries leading ASCII whitespace (`$head !== ''`), live Wikidot's `[[table(\s.*?)?]]` head grammar backtracks across `]]` through the invalid prefix to the closing `]]` before the first valid row. Folding that skipped prefix (up to its final `]]`) into `$head` and slicing `$rows` from `$lastInvalidRow + 1` lets `getAttrs()`/`buildAttrs()` naturally preserve the original table attributes while hoisting subsequent valid attribute pairs (such as `class="r1"` in `[[cell_ rowspan="1" class="r1"]]`) onto `<table>`.
  - When the opener is attributeless (`[[table]]`, `$head === ''`), no valid row follows the last invalid row, or the skipped prefix does not end with `]]`, `process()` returns `$matches[0]` so the table stays literal.
