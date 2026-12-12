# REFCORR214 — Footnote / Footnoteblock / ExplicitList / Strikethrough / Tableadv Live Parity (#512, #513, #514, #515, #516)

- **Base commit**: `1e51ed0a6e4ed6822076ad44fca268eab1e3a4d7`
- **Live ground truth**: `sandbox-for-codex.wikidot.com` (Account A, slugs `w90-s1-01`..`w90-s1-18`, 18/18 `saved_source_matches=True`, read via authenticated AMC `list/ListPagesModule` `%%content%%` + `viewsource/ViewSourceModule`)
- **Cases**: 18 total (5 corrections, 8 variations, 5 controls)

## Fixes

1. **#512 (`Footnoteblock.php`)**: `isBlankLineInsideExplicitList()` previously skipped `Footnoteitem:parabreak` only after a scored `[[/ul]]`/`[[/ol]]`, causing unscored `[[ul]]`/`[[ol]]` followed by a blank line and trailing text inside `[[footnote]]` to wrap the tail in `<p>` instead of emitting `<br />`. Extended the post-closer check to skip `parabreak` after any closed `[[/ul]]`/`[[/ol]]` (scored or unscored) so `ExplicitListParser` owns the post-list blank line.
2. **#513 (`Footnoteblock.php`, `ExplicitListParser.php`, `Strikethrough.php`)**: `--open` followed by a blank line, a scored `[[ul_]]`/`[[ol_]]`, another blank line, and `close--` (both inside `[[footnote]]` and at document root) crosses the scored list and strikes `open`, the list items, and `close` on live Wikidot. Updated `Footnoteblock::isBlankLineInsideExplicitList()` to skip `parabreak` immediately before a closed scored `[[ul_]]`/`[[ol_]]`, tagged scored-list lead `explicit_raw_nl` (without blank-line paragraphing or pipe-table lead) with `allow_strike => true`, and allowed `Strikethrough` to cross `allow_strike` `explicit_raw_nl` tokens (also stripping `
` on the `$offset === 0` fast exit).
3. **#514 (`Footnoteblock.php`)**: Non-empty `[[footnoteblock]]` with trailing horizontal spaces or tabs immediately before a scored `[[ul_]]`/`[[ol_]]` emits no `<br />` on live Wikidot. Tracked `$this->matchedBeforeScoredList` for any `[[footnoteblock]]` immediately followed by `
(?:[ 	]*
)*\[\[(?:ul|ol)_(?:\s[^\]]*)?\]\]` and omitted `$trailWs` in that position.
4. **#515 (`ExplicitListParser.php`)**: A scored `[[ul_]]`/`[[ol_]]` immediately following inline lead text on the same line as `[[cell]]`/`[[hcell]]` joins without `<br />` (emitting `explicit_raw_nl`, or `

` so `lead` wraps in `<p>lead</p>` when the scored list contains a blank-line paragraph inside `[[li]]`), while preserving `lead<br />` when `[[cell]]` is on its own preceding line (`refcorr155`).
5. **#516 (`ExplicitListParser.php`)**: `formatLiChunk()` now emits `explicit_empty` (`blank_sep => true`) immediately after synthetic `Paragraph:end` tokens inside `[[li]]` (mirroring `Paragraph::parse()`'s trailing `

`), preventing `Strikethrough` from matching a trailing `--` inside `<li><p>...</p></li>` across into a following `[[cell]]`.
