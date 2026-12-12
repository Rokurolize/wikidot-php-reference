# REFCORR220 — ExplicitList / Tableadv / Strikethrough Live Parity (#542, #543, #544, #545, #546, #547)

- **Base commit**: `ae3141299fe6c3a823259dcfe579a6d65409d94d`
- **Live ground truth**: `sandbox-for-codex.wikidot.com` (Account A, slugs `w95-s1-01`..`w95-s1-18`, 18/18 `saved_source_matches=True`, read via authenticated AMC `list/ListPagesModule` `%%content%%` + `viewsource/ViewSourceModule`)
- **Cases**: 18 total (6 corrections, 6 variations, 6 controls)

## Fixes (`text-wiki/Text/Wiki/Internal/ExplicitListParser.php`)

1. **#542**: When a scored uppercase/mixed-case `[[Ul_]]`/`[[Ol_]]` inside a table cell (`in_container`) contains a blank-line paragraph inside `[[Li]]`, close its `explicit_list_end` (`</ul>`) immediately before the first `Paragraph:start` token and register it in `$this->explicitBlocks` with `scored_li_had_blank => true`, so inline cell lead wraps in `<p>lead</p>` and following paragraphs/lists sit outside `</ul>`.
2. **#543**: When `[[/li]]` crosses an enclosing `[[/table]]` (`in_container` + `stripos($chunk, '[[/table]]') !== false`), emit a real `</li>` (`omit_close => false`) so Stage 2 `libtidy.so.58` reproduces live's `<ul><li style="list-style: none"><br />` repair for crossed `[[ol]]` while keeping crossed `[[ul]]` unchanged.
3. **#544**: When a root-level scored uppercase `[[UL_]]`/`[[OL_]]` (outside footnotes/containers) is followed by a blank line and another explicit list, close it cleanly into a sibling list (`explicit_list_start` + `explicit_list_end`) instead of leaving it open and nesting the following list.
4. **#545**: Guarded `$eofUpper` with `empty($stDead['scored'])` so scored uppercase `[[UL_]]`/`[[OL_]]` at EOF does not emit a spurious trailing `<br />` while preserving `<br />` for unscored `[[UL]]`/`[[OL]]`.
5. **#546**: Tagged the `explicit_raw_nl` emitted after `explicit_br_no_nl` on a blank line between an unscored `[[ul]]`/`[[ol]]` and a following explicit list with `'allow_strike' => true` so `Strikethrough` crosses the `<br />` break as on live Wikidot.
6. **#547**: When consuming the outer `[[/li]]` after a swallowed flattened uppercase list closer (`flatten_tail`) inside a scored list, drop whitespace-only `$chunk` and consume a single trailing `\n` after `[[/li]]` so no spurious `<br />` appears inside the flattened `<li>`.
