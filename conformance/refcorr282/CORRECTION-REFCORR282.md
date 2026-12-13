# REFCORR282: Tableadv & ExplicitListParser Live-Parity Fixes (#795–#800)

Live-verified on `https://sandbox-for-codex.wikidot.com` (Account A, `w141-fix795-01`..`w141-fix795-18`, 18/18 `saved_source_matches=true`) on 2026-12-13.

## Issues Closed

- **#795** (`rc282-01`..`rc282-03`, `Tableadv.php`): In `maskParsedNestedTables()`, forbid an intervening `[[row]]` opener in the lookahead that absorbs a redundant `[[/cell]][[/row]]` tail after a nested table so a subsequent outer `[[row]]` is never swallowed into the preceding cell.
- **#796** (`rc282-04`..`rc282-06`, `ExplicitListParser.php`): Allow `[[/li]]` and `[[/ul]]`/`[[/ol]]` on the same line (`\n?`) in `hasTrailingBlankLineAfterLiClose()` so blank-line paragraph splitting inside `[[li]]` with `Break` (` _\n`) is preserved before a following block.
- **#797** (`rc282-07`..`rc282-09`, `ExplicitListParser.php`): When `[[/ol]]` closes with loose tail text after a crossed `Div`/`Note`/`Collapsible` end inside `[[li]]`, wrap the trailing literal closer in `<ul><li style="list-style: none">...</li></ul>` matching live Stage 2 Tidy (while keeping `[[/ul]]` inline).
- **#798** (`rc282-10`..`rc282-12`, `ExplicitListParser.php`): Generalize `#791` in `postProcessExplicitLists()` to scored `[[ul_]]`/`[[ol_]]` and EOF, dropping the leading `\n` after `<Anchor:start>` and the stray `<Newline>` token left by `Anchor`'s stripped `\n[[/a]]`.
- **#799** (`rc282-13`..`rc282-15`, `ExplicitListParser.php`): Also drop an optional orphan `<Anchor:end>` after `<Newline>` and clear `scored_anchors` on outer scored `[[a_]]` so `<p><a ...></a></p>` wraps cleanly with no spurious `<br />`.
- **#800** (`rc282-16`..`rc282-18`, `ExplicitListParser.php`): Exclude scored `[[ul_]]`/`[[ol_]]` with real `[[li]]` alongside unscored `[[ul]]`/`[[ol]]` in `$preserveScoredNoLiBlank`.
