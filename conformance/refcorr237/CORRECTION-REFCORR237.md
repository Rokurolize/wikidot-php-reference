# REFCORR237 — Issue #622: Nested `Divalign` Inside `[[span]]`/`[[size]]` Trailing `<br /><br />`

- **Issue:** `#622`
- **Base commit:** `a954f4be8d0556b27bb2f33e7563058d16c0d2ab`
- **File changed:** `text-wiki/Text/Wiki/Parse/Default/Divalign.php`
- **Cases:** `12` total (`8` live-verified corrections, `4` controls), `12/12` live-verified on `https://sandbox-for-codex.wikidot.com` (`w100-s2-01`..`w100-s2-12`, Account B, `saved_source_matches=True`).

## Root Cause
When an alignment block (`[[=]]`/`[[<]]`/`[[>]]`/`[[==]]`) is nested inside an outer alignment block within an open unscored `[[span]]` or `[[size]]` scope and followed by tail text before the outer alignment closer, `Divalign::parse()` resolves the inner block on Pass 2+. Previously, `Divalign::_scanDivalign()` left `$endMode = 'none'` when the inner `Divalign:end` was followed by a single newline and tail text, so `Paragraph` skipped the `Divalign:end` run (because `divalign` is in `Paragraph::$skip`) and Stage 1 emitted bare `</div><br />\nC` instead of `<p></div><br />\nC</p>`. Stage 2 Tidy then omitted the trailing `<br />\n<br />` before the outer `</span></div>`.

## Fix
Added `Text_Wiki_Parse_Divalign::_inEnclosingDivalign($src, $offset)` to detect when an alignment block sits inside an already-tokenized enclosing `Divalign:start...Divalign:end` block. When inside an inline `[[span]]`/`[[size]]` scope and followed by a single newline + tail text inside an enclosing `Divalign`, `_scanDivalign()` now sets `$endMode = 'size_atom'`, prepending an empty `Size` atom before `Divalign:end` so `Paragraph` wraps the run in `<p>...</p>` and Stage 2 Tidy preserves `<br />\n<br />` before the closing `</span></div>`.
