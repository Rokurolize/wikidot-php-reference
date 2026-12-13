# REFCORR333: Live-Parity Fixes for `#972`, `#973`, and `#974`

## Summary
- **Issues**: `Rokurolize/wikidot-php-reference#972`, `#973`, `#974`
- **Production files**:
  - `text-wiki/Text/Wiki/Internal/ExplicitListParser.php`
  - `text-wiki/Text/Wiki/Parse/Default/List.php`
- **Live verification**: 16/16 cases captured on `https://sandbox-for-codex.wikidot.com` (`refcorr333-01`..`refcorr333-16`, `list/ListPagesModule` `separate="yes"` `%%content%%`, `saved_source_matches=True`).
- **Before -> After**: `4/16 PASS, 12/16 FAIL` -> `16/16 PASS, 0/16 FAIL`.

## Root Causes & Fixes
1. **`#972` (`ExplicitListParser.php`)**: Generalized scored-container handling from `in_note_or_collapsible_first` to `in_container && !in_table_cell && !li_leading_nl`, so scored `[[ol_]]`/`[[ul_]]` inside `[[note]]`/`[[collapsible]]` with preceding lead prose or inside `[[tabview]]` keeps `$liScored = true` (leaving post-pipe-table tails bare and collapsing plain blank-line splits) while preserving `#279` (`refcorr151`, where `[[li]]\n` has `li_leading_nl`).
2. **`#973` (`ExplicitListParser.php`)**: Added `$scoredTrailingTableBlank` and `$scoredTrailingTableDivalign` so a root-level scored `[[ul_]]`/`[[ol_]]` with a pipe table + tail followed by a trailing blank line (`\n\npara`) or immediately followed by `\n[[>]]`/`\n[[=]]` (`Divalign:start`) wraps the post-table tail in `<p>...</p>` (while also dropping `Div::process()`'s synthetic leading `Newline` token when a scored `[[ul_]]`/`[[ol_]]` is followed by `\n[[div]]`).
3. **`#974` (`List.php`)**: When a scored `[[div_]]` ends with a native list item and is immediately followed on the next line by another native list (no blank line), attach `<Div:end,scored>` to the preceding list item line before `parent::parse()` so the native list run spans the div closer and Stage 2 libtidy splits the post-div `* ` / ` # ` / `* ` items into sibling `<ul>` / `<ol>` / `<ul>` lists (matching live Wikidot).
