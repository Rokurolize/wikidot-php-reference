# REFCORR293 — Scored `[[a_]]` / `[[div_]]` Blockquote, Container & Deflist Parity (#843–#847)

## Issues Fixed

- **#843 & #845 (`Anchor.php`)**: Replaced single-point `$nlTok` insertion with a line-walking depth-drop check across `$body` whenever `$bqScoredJoin` fires on a cross-depth blockquote anchor (`$nextDepth < $curDepth`), skipping lines that end with a trailing ` _` Break (whose `<br />\n` already supplies the Stage 1 newline before `</blockquote>`). Fixes both multi-step depth bounces (`>>>` -> `>` -> `>>` + `>> tail`) and trailing ` _` Breaks before depth drops.
- **#844 (`Paragraph.php`)**: Tracked `$bqDepth` inside `collectScopedScoredAnchors()` so scored `[[a_]]` closers inside a `>` blockquote within `[[collapsible]]`, `[[tab]]`, unscored `[[div]]`, or `[[=]]` divalign are not suppressed by `scopedScoredAnchors`.
- **#846 (`Anchor.php`)**: Set `$startOpts['scored_after_block'] = true` when a pass-0 scored `[[a_]]` opens immediately at the start of a `>+ ` blockquote line, matching live Wikidot where scored `[[a_]]` glues onto `Blockquote:start` and keeps the blockquote run bare even with trailing inline text and continuation lines.
- **#847 (`Div.php`)**: Added a trailing `\n` after `$end` when scored `[[div_]]` opens inline on a `:` Deflist line so the following line starts a fresh `<p>` instead of being glued to the orphaned `Div:end` token as `<br />\nafter`.

## Live Verification

- **Account**: Account B (`https://sandbox-for-codex.wikidot.com`)
- **Slugs**: `w165-rc293-01` .. `w165-rc293-16` (16 cases, `saved_source_matches=True`, authenticated AMC `list/ListPagesModule` `separate="yes"` `%%content%%`)
- **Result**: `16/16` live-verified cases match `captures.json` and `expected.json`.
