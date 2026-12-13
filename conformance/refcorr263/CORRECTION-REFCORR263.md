# REFCORR263: Native List Trailing Text After Aligned/Floated `[[image]]` (#717)

- **Date**: 2026-12-13
- **Issue**: `Rokurolize/wikidot-php-reference#717`
- **Live Verification**: 16/16 cases captured on `https://sandbox-for-codex.wikidot.com` (`w117-fix717-01`..`w117-fix717-16`, Account B, authenticated AMC `list/ListPagesModule` `separate=yes` `%%content%%`, `saved_source_matches=true`).

## Root Cause
`Text_Wiki_Parse_Image` wraps aligned/floated `[[image]]` tokens (`f<`, `f>`, `=`, `<`, `>`) in `\n\n<tok>\n\n`, splitting the enclosing native list item into separate paragraph runs. When the image sits in the final item of a native `*` / `#` list (including nested native lists), the trailing text run ends with closing native `List` tokens only (`bullet_item_end` / `number_item_end` + `bullet_list_end` / `number_list_end`) with no following `start` token. `Text_Wiki_Parse_Paragraph::process()` fell through and wrapped that run in `<p>...</p>`, which Stage 2 Tidy repaired to `<p>text</p></li></ul>`, whereas live Wikidot keeps the trailing text bare inside `<li>...</li>`.

## Fix
In `text-wiki/Text/Wiki/Parse/Default/Paragraph.php`, suppress `<p>` wrapping in `process()` when a run contains `bullet_item_end` or `number_item_end` followed only by closing native `List` tokens and whitespace (`runHasNonCloseAfterNativeListItemEnd()`). Intermediate text between two floated images in the same list item (`rc263-11`), paragraphs after a blank line (`rc263-13`), unaligned inline images (`rc263-15`), and blockquotes (`rc263-16`) remain unchanged.
