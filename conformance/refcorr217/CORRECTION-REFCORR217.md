# REFCORR217 — Footnoteblock / ExplicitList / Strikethrough / Tableadv / Bibliography Live Parity (#527, #528, #529, #530, #531, #532)

- **Base commit**: `34a06ae2191f3c5c6f374fc7e67bb9d1ad6930dd`
- **Live ground truth**: `sandbox-for-codex.wikidot.com` (Account A, slugs `w93-s1-01`..`w93-s1-18`, 18/18 `saved_source_matches=True`, read via authenticated AMC `list/ListPagesModule` `%%content%%` + `viewsource/ViewSourceModule`)
- **Cases**: 18 total (6 corrections, 6 variations, 6 controls)

## Fixes (`text-wiki/Text/Wiki/Internal/ExplicitListParser.php`)

1. **#527**: When a BOF whitespace-only line (e.g. `[[footnoteblock]]   \n`) precedes an unscored `[[ul]]`/`[[ol]]` and a closed `[[table]]...[[/table]]` follows later in the document, `Tableadv` introduces a paragraph boundary and live wraps the leading `<br />` in `<p><br /></p>`. Emit a `Newline` token without `bare_list_lead` in that position while preserving bare `<br />` when no `[[table]]` follows.
2. **#528**: Added `'Bibliography'` to the list of block-start token rules (`Blockquote`, `Footnoteblock`, `Collapsible`, `Bibliography`) that receive a trailing `Newline` (`<br />`) after an unscored `[[ul]]`/`[[ol]]` closer.
3. **#529**: Tagged the `explicit_raw_nl` emitted immediately after `explicit_br_no_nl` on a blank line following an unscored `[[ul]]`/`[[ol]]` closer with `'allow_strike' => true`, allowing `Strikethrough` to cross the `<br />` break (both inside `[[footnote]]` and at document root) while preserving the blank-line barrier inside `[[li]]`.
4. **#530**: When an explicit list opened inside `[[table]][[cell]]`/`[[hcell]]` closes past `[[/table]]` at EOF, set `no_li_root => true` on its `explicit_list_end` token so `Paragraph` leaves the post-table literal tail bare instead of wrapping it in `<p>...</p>`.
5. **#531**: Excluded uppercase stack frames that have already absorbed a closer (`absorbed_close`) from competing for remaining closers during balanced nested-list demotion, skipped emitting a spurious `Newline` when an absorbed uppercase closer belongs to a scored `[[UL_]]`/`[[OL_]]`, and guarded `hasTrailingBlankLineAfterLiClose` / `$scoredTrailingFootnoteBlank` with `empty($stack[$liFrameIdx]['is_upper'])` so blank lines inside `[[UL_]][[LI]]...[[/LI]][[/UL]]` inside `[[footnote]]` collapse cleanly before a nested `[[ol_]]`.
6. **#532**: Relaxed the inline `[[cell]]`/`[[hcell]]` lead-prose matcher before scored `[[ul_]]`/`[[ol_]]` so it matches `[[cell]]`/`[[hcell]]` even when preceded by `[[table]][[row]]` or an earlier cell on the same line, eliminating the spurious `<br />` inside leading strikethrough or prose spans.
