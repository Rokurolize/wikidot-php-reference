# REFCORR294 — ExplicitListParser Live-Parity Fixes (#848, #849)

Live-verified on `https://sandbox-for-codex.wikidot.com` (Account A, slugs `w166-rc294-01`..`w166-rc294-12`, `saved_source_matches=True`, 12/12 PASS).

## Fixes

1. **#848** (`01`–`06`): Single-line uppercase `[[UL]]` / `[[OL]]` / `[[UL_]]` followed by trailing prose (`\n\npara` or `\npara`):
   - Tracked `had_nl_after_open` on list frames in `ExplicitListParser.php` and extended EOF absorbed-uppercase closer synthesis (`explicit_item_end` + `explicit_list_end`) to root-level single-line uppercase lists with `has_li` and trailing single-line text `$rest` (preserving EOF unclosed control `06` and existing multi-line `refcorr85`/`refcorr106`/`refcorr110` pins).
2. **#849** (`07`–`12`): Crossed `[[collapsible]]` / `[[note]]` / `[[div]]` inside `[[ul]]`/`[[ol]]` followed by trailing text inside `[[li]]` and a literal container closer (`\n[[/collapsible]]` / `\n[[/note]]` / `\n[[/div]]`) after `[[/ul]]`/`[[/ol]]`:
   - At root list close when `trim($chunk) === ''` and `$out` ends with `Paragraph:end` + trailing list tokens, absorbed the trailing literal container closer into the paragraph (`' '` separator for blank-line paragraphs `<p>b [[/collapsible]]</p>`, `''` separator when `<Paragraph:start><Collapsible:end>\nb` unwraps to `<br />\nb[[/collapsible]]`) and emitted `explicit_empty(blank_sep)` after `explicit_list_end` so subsequent `\n\npara` stays wrapped in `<p>para</p>`.
