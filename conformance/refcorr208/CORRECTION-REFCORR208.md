# REFCORR208 — Wave 86 Slot 1 (#488, #489, #490, #491, #492, #494)

Live-verified against `sandbox-for-codex.wikidot.com` (Account B, slugs `w86-s1-01` through `w86-s1-18`, authenticated AMC `list/ListPagesModule` `%%content%%`, `saved_source_matches=True` on all 18/18 cases) from `origin/main` (`c7a0014aba107e1603ad772364ebf4ab95b85406`).

## Summary of fixes

- **#488 (`ExplicitListParser.php`)**: In `formatLiChunk()`, treat trailing native `bullet_list_end` and `number_list_end` tokens like `Blockquote:end` / `Horiz` under `$skipLastAfterBlockquote`, keeping plain prose immediately following a native `*`/`#` list inside `[[li]]` unwrapped (`plain after nat<br />`) instead of `<p>plain after nat<br /></p>`.
- **#489 (`ExplicitListParser.php`)**: In `formatLiChunk()`, only strip a trailing `
` after a line-anchored pipe-table row preceded by `
` (not at `^` on the first line of `[[li]]`, where `Table` does not match and the literal row preserves its trailing `<br />`) and only when no following `[[li]]` sits after `[[/li]]` (preventing `Table` from swallowing subsequent items). Live capture `w86-s1-05` (`[[ol]]
[[li]]
||a||b||
[[/li]][[/ol]]`) also supersedes the unverified synthetic control `ctrl-i294-ol-li-real-pipe-table` in `conformance/refcorr155/verify_refcorr155.py` (historical `refcorr155` files remain untouched).
- **#490 & #491 (`ExplicitListParser.php`)**: In `formatLiChunk()`, when `splitExplicitItemSegments()` consumes `

` after a line-anchored pipe-table row (`/
\|\|[^
]*\|\|[ 	]*$/`), restore a terminating `
` before appending the next segment and track `$prevWasTable` so `Table` does not match across the boundary and drop trailing prose (#490, scored and unscored) or truncate a following native `*`/`#` list (#491).
- **#492 (`Deflist.php`)**: In `Deflist::process()`, narrow the REFCORR193 `#432` scored-list guard so a `: term : def` line glued to a scored `[[ul_]]`/`[[ol_]]` stays literal only when nothing non-whitespace follows the closing `explicit_list_end` on the same line; when trailing text follows (such as `: c : d` or plain prose), `Deflist` parses the glued span into `<dl>`.
- **#494 (`ExplicitListParser.php`)**: In `finalizeExplicitListBoundaries()`, track `$pendingScoredLeadEndKeys` across chains of adjacent scored explicit lists (`[[ul_]]` + `[[ol_]]` + ...) so that when trailing prose follows the final list in the chain, `no_li_root` is unset on the leading list(s) too, allowing `Paragraph` to wrap the preceding lead prose in `<p>`.
