# REFCORR335 — Explicit List Footnote Block, Post-Blank Wikilink/Aligned-Image, and Pipe-Table Lead Seams (#979, #980, #981)

Live-captured on `https://sandbox-for-codex.wikidot.com` (`refcorr335-01`..`refcorr335-16`, `16/16 saved_source_matches=True`, authenticated AMC `list/ListPagesModule` with `separate="yes"` and `%%content%%`).

## Issues Fixed

1. **#979 (`refcorr335-01`..`refcorr335-05`)**: `ExplicitListParser::hasTrailingBlankLineAfterLiClose()` previously ignored only `Footnoteitem:end`, mistaking `Footnoteblock:start` (auto-appended at EOF or explicit `[[footnoteblock]]`) after `[[/ul]]`/`[[/ol]]` for authored trailing content and spuriously wrapping earlier `[[li]]` blank-line tails in `<p>...</p>`. Ignoring `Footnoteblock:start` matches live Wikidot across all 5 cases.
2. **#980 (`refcorr335-06`..`refcorr335-11`)**: In `ExplicitListParser::finalizeExplicitListBoundaries()`:
   - Added `'Freelink'` (`[[[page|label]]]`, parsed before `List`) to `$blankNlInlineTok` so unscored `[[/ol]]`/`[[/ul]]` + blank line + wikilink emits `<br />\n` + bare prose instead of `<p>...</p>` (`06`, `07`; control `08` external URL unchanged).
   - Excluded block-aligned `[[f>image ...]]`/`[[f<image ...]]`/`[[=image ...]]`/`[[<image ...]]`/`[[>image ...]]` after unscored `[[/ol]]`/`[[/ul]]` + blank line from `<br />` injection (`09`, `10`; inline `[[image ...]]` control `11` unchanged).
3. **#981 (`refcorr335-12`..`refcorr335-16`)**:
   - In `ExplicitListParser::formatLiChunk()`, when `$pipeLead` is true (scored `[[ul_]]`/`[[ol_]]` preceded by a pipe-table row) and `$scoredNonFinalWrap` wraps the post-blank segment in `<p>...</p>`, emit `\n\n` before `Paragraph:start` instead of `explicit_raw_nl` so `Table.php` terminates at the blank line instead of swallowing across subsequent lists (`12`, `13`; controls `14`–`16` unchanged).
   - Extended `$scoredTrailingTableDivalign` to cover a trailing blank line followed by another explicit list `[[ul]]`/`[[ol]]`, wrapping the post-table tail inside the scored `[[ul_]]` in `<p>...</p>` (`12`) while preserving bare tails before `[[div]]` (`refcorr333`).

## Verification

- **Before fix**: `5/16 PASS, 11/16 FAIL` (`08`, `11`, `14`, `15`, `16` PASS; `01`–`07`, `09`–`10`, `12`–`13` FAIL).
- **After fix**: `16/16 PASS, 0/16 FAIL`.
