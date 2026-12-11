# REFCORR171 — Footnoteblock / Newline Parity (`#363`, `#364`)

Date: 2026-12-12  
Base: `dea07f6135ee2f217abadb352b0b3d5659eb047c` (`origin/main`)  
Branch: `fix/wave58-php-fnblock-bq-table`

## Fixed Issues

### `#363` — Duplicate `[[footnoteblock]]` drops `<br />` on first mid-document `[[footnoteblock]]` with trailing horizontal whitespace
- **File**: `text-wiki/Text/Wiki/Parse/Default/Footnoteblock.php`
- **Root cause**: `Footnoteblock::process()` tested `preg_match('/\[\[footnoteblock(?:\s+[^\]]+)?\]\][ \t\r\n]*\z/s', $this->wiki->source)` against the entire source string. When a second `[[footnoteblock]]` sat at EOF, the check matched the second directive and misclassified the first (mid-document) `[[footnoteblock]]` as EOF, suppressing its `$trailWs`.
- **Fix**: Capture the exact match offset in `Footnoteblock::parse()` via `preg_match(..., PREG_OFFSET_CAPTURE)` and record `$this->matchedAtEof` strictly from whether only `[ \t\r\n]*` follows *this* matched `[[footnoteblock]]`.
- **Live witnesses**: `w57-s1-min-04c` (issue witness), `w58-s3-363-var-spaces` (Account B variation).

### `#364` — Non-empty `[[footnoteblock]]` with trailing horizontal whitespace before scored `[[a_]]` emits spurious `<br />`
- **File**: `text-wiki/Text/Wiki/Parse/Default/Newline.php`
- **Root cause**: When a mid-document non-empty `[[footnoteblock]]` has trailing horizontal whitespace before a scored `[[a_]]`, `Footnoteblock` emits `<Footnoteblock:end>\n<ws>` and `Anchor` strips the blank line/newline after `<ws>`, leaving `<Footnoteblock:end>\n<ws><Anchor:start,scored>`. `Newline::parse()` then converted that single `\n` into `<br />`.
- **Fix**: In `Newline::_betweenBlocks()`, suppress the single newline when `$prevFull` is `Footnoteblock:end` and `$nextFull` (skipping horizontal whitespace) is `Anchor:start` with `!empty($nextFull[1]['scored'])`.
- **Live witnesses**: `w57-s1-min-05` (issue witness), `w58-s3-364-var-singlenl` (Account B variation), `w58-s3-364-ctrl-unscored` (Account B unscored `[[a]]` control).

## Deferred Issues (Out of Owned File Scope — Avoided Merge Conflicts)

### `#369` — `>` blockquote containing multiline `[[a_]]` swallows following `|| pipe table ||`
- **Owner**: Wave 58 Slot 4 (`text-wiki/Text/Wiki/Parse/Default/Anchor.php`).
- **Diagnosis**: `Anchor` runs before `Blockquote` and `Table`. In `Anchor.php:499`, `$nextIsBlock` does not include pipe tables (`[ \t]*\|\|`), so `Anchor::parse()` consumes the `\n` before `|| a || b ||` and splices it onto `> Q2<Anchor:end,scored>` before `Blockquote` or `Table` run. Once spliced, downstream rules cannot distinguish `> Q2[[/a]]\n|| a || b ||` from same-line `> Q2[[/a]]|| a || b ||`.

### `#370` — `> a\n>\n> [[ul_]]...\n>\n> [[footnoteblock]]` emits spurious `<br />` after `a` inside `<blockquote>`
- **Owner**: Wave 58 Slot 2 (`text-wiki/Text/Wiki/Internal/ExplicitListParser.php`).
- **Diagnosis**: In `ExplicitListParser.php:688`, `finalizeExplicitListBoundaries()` gates the preceding-line `explicit_raw_nl` rewrite for scored `[[ul_]]`/`[[ol_]]` behind `&& !$this->isOnlyBlockquoteEnds(substr($source, $afterEnd), $delim, $d)`. When `[[ul_]]` sits inside `<blockquote>` followed by `Blockquote:end`, `ExplicitListParser` skips emitting `explicit_raw_nl`, leaving a raw `\n` that `Newline` turns into `<br />`. Because `ExplicitListParser` does not record a `scored` flag on `explicit_list_start`/`explicit_list_end` tokens (lines 268-276), `Newline.php` cannot distinguish scored `[[ul_]]` (no `<br />`) from unscored `[[ul]]` (requires `<br />`).
