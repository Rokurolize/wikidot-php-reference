# REFCORR303 — Anchor/Blockquote Nested `[[a_]]`, Concatlines Demoted `[[div]]`, Anchor Distant `[[/a]]` (#882, #883, #884)

Live-verified on `https://sandbox-for-codex.wikidot.com` (Account B, slugs `rc303-01`..`14`, `saved_source_matches=True` on all 14 cases).

## Root Causes & Fixes
1. **#882 (`Anchor.php`)**:
   - When a split scored `[[a_]]` sits on a `> ` / `>> ` blockquote line and `$segBody` is solely a newline + same-depth `>+ ` prefix leading into a nested `[[a]]`, strip that redundant prefix (setting `$segBqWrap = true`) instead of prepending `\n` and hoisting its trailing space across `</a>` (which produced `\n>#tok# ` and caused `Blockquote.php` to drop the entire inner line).
   - When an outer scored `[[a_]]` outside a blockquote wraps `> [[a]]...[[/a]]`, hoist `\n>+ ` intact into `$segTrail` and propagate `scored_anchors` to `$lastSegEndTok`.
   - When a split nested scored `[[a_]]` on a `>+ ` line has `$emitConsumed` equal solely to `\n` + same-depth `>+ `, strip it and join a following same-depth `>+ ` text line directly onto `</a>`.
2. **#883 (`Concatlines.php`)**:
   - Only apply the `R11-CONCAT` synthetic space before a standalone `[[div...]]` opener line when that `[[div...]]` is not demoted to literal text by an immediately following scored `[[a_]]`/`[[span_]]` or missing matching `[[/div]]`.
3. **#884 (`Anchor.php`)**:
   - When an unscored outer `[[a]]` wraps a scored inner `[[a_]]` and consumes a distant `[[/a]]` across a blank line (`$emitConsumed` starting with `\n\n`), unset `scored_anchors` on `$lastSegEndTok` (so `Paragraph` wraps the preceding `<a>...</a>` run in `<p>`) and emit the trailing scored closer after `$emitConsumed` (leaving the tail paragraph bare).
