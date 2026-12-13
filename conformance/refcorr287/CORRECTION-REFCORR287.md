# REFCORR287 — ExplicitListParser Live-Parity Fixes (#813–#819)

Live-verified on Account A (`https://sandbox-for-codex.wikidot.com`, slugs `w145-fix813-01`..`w145-fix813-18`, `saved_source_matches=true`, authenticated AMC `list/ListPagesModule` `separate="yes"` `%%content%%`).

## Fixes

- **#813**: Scored `[[ul_]]`/`[[ol_]]` non-final `[[li]]` with blank line wraps `<p>` on its final segment when followed by a real sibling `[[li]]` and a trailing blank-line block.
- **#814**: `$preserveScoredNoLiBlank` treats `Tabview` `tabEnd` as a break block (keeping `tail1` bare inside `[[tab]]`) and preserves the blank line inside `in_table_cell` (wrapping `<p>tail1</p>` inside `[[cell]]`).
- **#815**: Scored `[[ul_]]`/`[[ol_]]` inside unscored `[[span]]` consumes leading/trailing newlines adjacent to `<Span:start>`/`<Span:end>`, and `span_blank_loose_tail` moves `Paragraph:end` after loose tail text so `s2` and `tail1` join in `<p><span>s2tail1</span></p>` for both `[[span]]` and `[[span_]]`.
- **#816**: Tracks `li_after_crossed_div` on crossed `[[div]]` inside `[[ol_]]` to emit `<li style="list-style: none">[[/div]]</li></ul>` in the same `<ul>` (with or without loose tail), and emits a single space instead of `<ul><li style="list-style: none">` inside `in_table_cell`.
- **#817**: Uppercase `[[UL]]`/`[[LI]]` with blank line in non-final `[[LI]]` splits into `<ul><li>u1</li></ul>` + `<p>u2</p>` (closing `</li></ul>` after trailing `para`) or bare `u2` at EOF.
- **#818**: `[[ul]]`/`[[ol_]]` + `[[li]]` crossing `[[/cell]][[/row]][[/table]]` with post-table blank-line tail text preserves the tail outside the table and joins it with trailing `para` inside a single `<p>` (`<br />
` for unscored, space for scored).
- **#819**: `splitExplicitItemSegments()` tracks literal `[[table...]]`/`[[/table]]` depth so blank lines inside `[[table]][[row]][[cell]]...[[/cell]][[/row]][[/table]]` stay intact for `Tableadv`.
