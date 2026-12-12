# REFCORR243 — Issues #643–#647 (`Newline` / `Divalign` / `Anchor`)

Live-verified on `https://sandbox-for-codex.wikidot.com` (Account B, `w103-rc243-01`..`w103-rc243-16`, `saved_source_matches=True`, 16/16 exact normalized match).

- **#643 (`Newline.php`):** Strip `Table:table_start`..`Table:table_end` spans before checking `$sinceText` in `$divalignSegmentBreaks` so pipe-table cells after `Divalign:end` inside `[[span]]`/`[[size]]` + `[[table]][[cell]]` do not trigger spurious `<br />\n<br />` after `</table>`.
- **#644 (`Newline.php`):** Add `Note` to `$blockStartRules` and `$enclosingBlockRules`, and include `Note` in `_afterDivalignSpanEndBeforeScoredBlock()` so `[[size]]`/`[[span]]` wrapping an alignment block before `[[span_]]` wrapping `[[note]]` does not inject spurious `<br />\n<br />` inside `<div class="wiki-note">`.
- **#645 (`Divalign.php`):** Add `_inOpenAnchor()` and set `$endMode = 'size_atom'` on a nested `Divalign` inside an open `[[a]]` so Stage 2 Tidy preserves `<br />\n<br />` before `</a></div>` when followed by a scored `[[a_]]` with interleaved alignment blocks.
- **#646 (`Newline.php`):** Recognize `Divalign:end` + `Size:end` before a new `Span`/`Size` opener in `$directInlineLead` so `[[size]]` wrapping an alignment block before `[[span]]`/`[[size]]` wrapping `[[bibliography]]` emits the leading `<span...><br />\n<br /></span>` before `<div class="bibitems">`.
- **#647 (`Anchor.php`):** Include `Bibliography` alongside `Math` when suppressing blank-line pre-splitting of unscored `[[a]]` so Stage 2 Tidy redistributes the single `<a>` cleanly without duplicating `<a></a>` or emitting a trailing `<p><a></a></p>`.
