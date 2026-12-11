# CORRECTION-REFCORR135: Wave 42 Batch C — `ExplicitListParser` Blockquote & Post-List Deflist/Table Boundaries (#237, #238)

REFCORR135 resolves two live-verified parity divergences in `Text_Wiki_Internal_ExplicitListParser` filed from the Wave 41 parity sweeps against `sandbox-for-codex.wikidot.com` (`Rokurolize/wikidot-php-reference#237`, `#238`). All verification ran 100% offline (`OFFLINE_LOCK=1 WIKIDOT_LIVE_DISABLED=1`) using the saved-page live HTML recorded in those issues.

## Summary of fixes

- `#237` (`Internal/ExplicitListParser.php`): Drop the EOF anchor from `isOnlyBlockquoteEnds()` so it checks whether `$rest` begins with `\n*` followed by a `Blockquote:end` token rather than requiring `Blockquote:end` tokens all the way to EOF. Restores the trailing `<br />` before `</blockquote>` and keeps preceding quote prose bare (without spurious `<p>...</p>` wrapping) when content follows the blockquote (`w41-s8-36`, `w41-s8-37`).
- `#238` (`Internal/ExplicitListParser.php`): In `finalizeExplicitListBoundaries()`, when a blank line (`\n{2,}`) after `[[/ul]]`/`[[/ol]]` is followed by downstream line-anchored `Deflist` (`: `) or native `Table` (`||`), preserve a literal `\n` instead of replacing all newlines with `explicit_br_no_nl` + `explicit_raw_nl` tokens. Allows `Deflist` and `Table` to match while letting `Newline` emit the single `<br />` between `</ul>`/`</ol>` and `<dl>`/`<table>` (`w41-s8-38`) without altering single-newline controls (`w41-s8-39`) or normal blank-line prose.
