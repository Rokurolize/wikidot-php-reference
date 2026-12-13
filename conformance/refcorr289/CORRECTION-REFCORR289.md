# REFCORR289 — ExplicitListParser Live-Parity Fixes (#825–#829)

Live-verified on `https://sandbox-for-codex.wikidot.com` (Account A, slugs `w148-fix825-01`..`w148-fix825-16`, `saved_source_matches=True`, 16/16 PASS).

## Fixes

1. **#825** (`01`–`03`): Uppercase scored `[[UL_]]`/`[[OL_]]` with non-final `[[LI]]` containing blank-line splits (`a\n\nb`) and uppercase `[[UL]]` with a nested list containing a `<p>` split (`b\n\nc`):
   - Generalized `$upperFollowLiTrailing` and `$upperSplitBare` in `ExplicitListParser.php` to include scored uppercase frames (guarding `$upperSplitBare` against block-token second segments so native nested lists inside `[[Ol_]]` are preserved), passed `!$upperFollowLiTrailing` into `formatLiChunk()`'s `$scored` parameter, and propagated `upper_li_had_p_split` when a prior nested list inside the uppercase frame emitted a `Paragraph` token.
2. **#826** (`04`–`07`): Multi-segment `[[li]]` and loose-tail handling inside `[[span]]`/`[[span_]]`:
   - Guarded `formatLiChunk()`'s `<br />\n<br />` emission inside `$insideSpan` to `$idx === 0` so 3+ segment items do not emit spurious `<span><br />\n<br /></span>` between middle paragraphs.
   - Allowed single-newline loose tails after `[[/li]]` in `$spanBlankLooseTail` (excluding following `[[li]]` or list closers).
   - Prevented `span_blank_loose_tail`'s `Paragraph:end` lookback at root list close from crossing an inner `explicit_list_end` token.
3. **#827** (`08`–`10`): Crossed `[[note]]`/`[[collapsible]]` inside `[[ol_]]` followed by a sibling `[[li]]`:
   - Generalized `li_after_crossed_div` to `li_after_crossed_container` across `Div`, `Note`, and `Collapsible` so trailing literal `[[/note]]`/`[[/collapsible]]` is emitted as `<li style="list-style: none">...</li>` in the same `<ul>` as the sibling `<li>` (both with and without loose tail text).
4. **#828** (`11`–`12`): `[[ol_]]` with `[[table]]...[[/table]]` immediately followed by crossed `[[div]]d1[[/div]]` + loose tail:
   - Separated the synthetic trailing `<ul><li style="list-style: none">[[/div]]</li></ul>` with `\n\n` so `Paragraph` wraps `[[div]]d1` in `<p>[[div]]d1</p>` matching `[[ul_]]` and live Wikidot.
5. **#829** (`13`–`16`): Scored `[[ul_]]`/`[[ol_]]` with no valid `[[li]]`, a `Break` token, and multi-segment blank-line loose tails (`\n\ntail1\n\ntail2`) inside `[[note]]`/`[[collapsible]]`/`[[div]]`/`[[div_]]`:
   - Preserved the blank line after literal `[[/li]]` in `$preserveScoredNoLiBlank` and wrapped middle segments (`tail1`) in `<p>...</p>` while leaving the final segment (`tail2`) bare.
