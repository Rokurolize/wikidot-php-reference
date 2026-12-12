# REFCORR196 — Wave 78 Slot 3 (#453, #454, #455, #456)

Live-verified fixes for explicit-list, paragraph, ifexpr-boundary, and no-`[[li]]` list-wrapper parity (`sandbox-for-codex.wikidot.com`, Account B, slugs `w78-s3-*`, 16/16 live-verified byte-exact against saved pages via authenticated GET `#page-content` and `viewsource/ViewSourceModule`, base `332cb31c89a80b766da882d4d9ca303dd6f4b940`).

## Fixes

- **#453 (`Paragraph.php`, `ExplicitListParser.php`)**: In `Paragraph::runIsBlockLeadSegments()`, track when an `explicit_list_end` precedes an adjacent `explicit_list_start` and record whether its opening `explicit_item_start` carries `split_lead => true`. Trailing literal text (such as `[[/li]]` after `<dl>`) now wraps in `<p>...</p>` when followed by an adjacent explicit list whose opening `[[li]]` splits across a heading or horizontal rule (unless split by `[[code]]`), while staying unwrapped when the adjacent list has no internal split; in `ExplicitListParser::formatLiChunk()`, trailing prose after `Horiz` inside `[[li]]` without an enclosing container or trailing blank line also stays bare rather than wrapping in `<p>`.
- **#454 (`ExplicitListParser.php`, `Render/Xhtml/List.php`)**: When `[[/li]]` closes with `omit_close => true`, ends with trailing horizontal whitespace, and is immediately followed on the next line by literal loose text (not a list closer, nested list opener, valid `[[li]]`, or blank line), record `trail_space => true` on `explicit_item_end` and emit `' '` in `Text_Wiki_Render_Xhtml_List::token()` so `Tighten`'s pre-`*_item_end` trim does not collapse the separating space.
- **#455 (`ExplicitListParser.php`)**: In `ExplicitListParser::finalizeExplicitListBoundaries()`, when 3 or more newlines follow `[[/ul]]`/`[[/ol]]` (produced when `[[#ifexpr]]` expands to empty after `Prefilter` collapses raw blank lines to `\n\n`), consuming one newline leaves `\n\n` instead of `\n` or a synthetic `<br />`, eliminating the spurious `<br />` before downstream definition lists, pipe tables, and paragraphs while preserving `<br />` for standard 2-newline blank lines.
- **#456 (`ExplicitListParser.php`)**: Restrict `ak-101`'s `explicit_none_item_start`/`explicit_none_item_end` wrap in no-`[[li]]` explicit lists to chunks containing a genuinely stray (unmatched) block closer via `hasStrayBlockCloser()`. Matched block pairs such as `+ H` (`Heading:start`...`Heading:end`) or `[[div]]...[[/div]]` directly inside `[[ol]]`/`[[ul]]` now stay bare for Stage 2 `libtidy` to wrap in `<li style="list-style: none; display: inline">`.

## Verification

- `conformance/refcorr196/verify_refcorr196.py`: 16/16 cases (4 corrections, 7 variations, 5 controls), all 16 live-verified on `sandbox-for-codex.wikidot.com` with Account B.
