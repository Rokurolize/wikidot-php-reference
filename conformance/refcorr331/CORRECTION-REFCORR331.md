# REFCORR331: Live-Parity Fixes for `#965` and `#966`

## Summary
- **Issues**: `Rokurolize/wikidot-php-reference#965`, `Rokurolize/wikidot-php-reference#966`
- **Production files**:
  - `text-wiki/Text/Wiki/Internal/ExplicitListParser.php`
  - `text-wiki/Text/Wiki/Parse/Default/Newline.php`
- **Live verification**: 16/16 cases captured on `https://sandbox-for-codex.wikidot.com` (`refcorr331-01`..`refcorr331-16`, `list/ListPagesModule` `separate="yes"` `%%content%%`, `saved_source_matches=True`).
- **Before -> After**: `7/16 PASS, 9/16 FAIL` -> `16/16 PASS, 0/16 FAIL`.

## Root Causes & Fixes
1. **`#965` (`ExplicitListParser.php`)**: When a scored `[[ol_]]`/`[[ul_]]` is the first child inside `[[note]]` or `[[collapsible]]` (immediately after `<Note:start>` / `<Collapsible:start>` with no preceding lead text), `in_container` previously forced `$liScored = false`, wrapping post-pipe-table tails and blank-line splits inside `[[li]]` in `<p>...</p>`. Tracking `in_note_or_collapsible_first` keeps `$liScored = true` (and excludes `in_container` from `$scoredNonFinalWrap`) while preserving `#279` (`refcorr151`) when lead prose precedes `[[ol_]]` inside `[[note]]`/`[[collapsible]]`.
2. **`#966` (`Newline.php`)**: When a scored `[[div_]]` ends with a native markdown list (`bullet_list_end` / `number_list_end`) and is followed on the next line by an unscored `[[ol]]`/`[[ul]]` (`explicit_list_start`), live Wikidot emits `</div>\n<ol>` with no `<br />` (while keeping `<br />` for plain-text `[[div_]]` and unscored `[[div]]`). `Newline::_betweenBlocks()` now absorbs the layout newline for that exact `<bullet_list_end|number_list_end>\s*<Div:end,scored>\n<List:explicit_list_start>` boundary.
