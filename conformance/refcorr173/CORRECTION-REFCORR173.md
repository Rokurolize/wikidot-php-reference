# REFCORR173 — Anchor / Blockquote Pipe Table & Scored Explicit List Parity (`#369`, `#370`)

Date: 2026-12-12  
Base: `62b4abd5ff3c1dd1980a5fb0925684c8aa4dae8e` (`origin/main`)  
Branch: `fix/wave59-php-anchor-list-369-370`

## Fixed Issues

### `#369` — `>` blockquote containing multiline `[[a_]]` swallows following `|| pipe table ||` into `<blockquote><p>`
- **File**: `text-wiki/Text/Wiki/Parse/Default/Anchor.php`
- **Root cause**: `Anchor::parse()` runs before `Blockquote` and `Table`. When a scored `[[a_]]` sits on a `> ` blockquote line (`$inBqLine`) and is followed by a non-blockquote pipe table (`\n|| a || b ||`), `$nextIsBlock` did not treat `[ \t]*\|\|` as a block boundary, so `Anchor` consumed the `\n` and spliced `|| a || b ||` onto the blockquote line. Conversely, when followed by a same-depth blockquote pipe-table line (`\n> || a || b ||`), deferring the join until `Colortext` allowed `Table` to parse `|| a || b ||` as a `<table>` instead of keeping it literal inside `<blockquote>`.
- **Fix**: When `$inBqLine` is true, treat a non-blockquote `\n{1,2}[ \t]*\|\|` as `$nextIsBlock = true` (preserving top-level `[[a_]]...\n|| a || b ||` joining), and when followed by a same-depth blockquote pipe-table line (`\n> || ...`), consume the `\n> ` prefix immediately while keeping `$bqScoredJoin = true`.
- **Live witnesses**: `w57-s1-min-10` (issue witness), `w59-s2-369-var-inside-bq`, `w59-s2-369-var-singleline`, plus controls `w59-s2-369-var-toplevel`, `w59-s2-369-ctrl-prose`, `w59-s2-369-ctrl-unscored`.

### `#370` — `> a\n>\n> [[ul_]]...\n>\n> [[footnoteblock]]` emits spurious `<br />` after `a` inside `<blockquote>`
- **File**: `text-wiki/Text/Wiki/Internal/ExplicitListParser.php`
- **Root cause**: `ExplicitListParser::finalizeExplicitListBoundaries()` gated the preceding-line `explicit_raw_nl` rewrite for scored `[[ul_]]`/`[[ol_]]` behind `&& !$this->isOnlyBlockquoteEnds(substr($source, $afterEnd), $delim, $d)`. When a scored list sat inside `<blockquote>` followed by `Blockquote:end`, the preceding `\n` stayed raw and `Newline` converted it into `<br />`. Additionally, unscored lists followed by a step-down/blank-line `Blockquote:end` (`\n{3,}`) skipped `<p>a<br /></p>` wrapping.
- **Fix**: Bypass the `isOnlyBlockquoteEnds` gate when `$scored` is true (emitting `explicit_raw_nl` and `no_li_root => true` so `a` stays bare without `<br />`), and also bypass for unscored lists when `substr($source, $afterEnd)` begins with `\n{3,}<Blockquote:end>` (matching live's `<blockquote>\n<p>a<br /></p>\n<ul>...</ul>\n</blockquote>` while preserving unscored no-footnoteblock `<blockquote>a<br />\n<ul>...</ul>\n<br /></blockquote>`).
- **Live witnesses**: `w57-s1-min-12` (issue witness), `w59-s2-370-var-ol`, `w59-s2-370-var-no-fnb`, `w59-s2-370-var-single-nl`, `w59-s2-370-ctrl-unscored-fnb`, plus control `w59-s2-370-ctrl-unscored-no-fnb`.
