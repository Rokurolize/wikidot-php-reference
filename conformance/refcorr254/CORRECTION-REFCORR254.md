# REFCORR254 — Fix ExplicitListParser second-order live-parity issues #684, #685, #686, #687, #688, #689

## Issues Fixed
- **#684**: Swallowing the closer of a flattened scored uppercase `[[UL_]]`/`[[OL_]]` (`flatten_tail`) only consumed a single `\n`, leaving the second `\n` of a blank line (`\n\n`) to emit a spurious `<br />` before trailing text (while unscored `[[UL]]`/`[[OL]]` consumes a single `\n`).
- **#685**: `$closeUpperAsSibling` did not exclude `Divalign` (`[[=]]`, `[[>]]`, `[[<]]`, `[[==]]`), falsely closing scored uppercase `[[UL_]]`/`[[OL_]]` as a sibling list instead of nesting the following explicit list.
- **#686**: `$liOpenSpan` only checked `openTokenDepth($out, 'Span') > 0` before the current `[[li]]`, missing a `[[span]]` opened inside `$chunk` of the current `[[li]]` and crossing `[[/li]]`/`[[/ul]]`, which dropped `<br />\n<br />` before `<p>` on blank lines.
- **#687**: `formatLiChunk()` suppressed `<p>...</p>` on the trailing blank-line segment for all `Span` tokens under `[[ul_]]`/`[[ol_]]`, including unscored `[[span]]` where live Wikidot still wraps the trailing segment in `<p><span>...</span></p>`.
- **#688**: `$bareAtBoundary` left multi-line lead prose (e.g. literal `[[=]]\nlead`) unwrapped before an unscored `[[ul]]`/`[[ol]]` at EOF even when the list contained an internal blank line (`blank_sep`/`Paragraph`) inside `[[li]]`.
- **#689**: Scored `[[ul_]]`/`[[ol_]]` with a blank-line `[[li]]` inside `[[table]][[row]][[cell]]`/`[[hcell]]` only matched same-line `[[cell]]lead`, omitting `<p>lead</p>` when `lead` sat on its own line after `[[cell]]\n`.

## Changes
In `text-wiki/Text/Wiki/Internal/ExplicitListParser.php`:
1. Track `swallow_<tag>_scored` alongside `swallow_<tag>` so swallowed flattened scored closers consume `\n{1,2}` and unscored closers consume `\n`.
2. Track `in_divalign` on list stack frames and require `empty($stack[$foundIdx]['in_divalign'])` in `$closeUpperAsSibling`.
3. Detect open `Span` across `$out . $chunk` for `$liOpenSpan` and add `inScoredSpan()` so `formatLiChunk()`'s bare-trailing-segment branch only applies to scored `[[span_]]`.
4. Suppress `$bareAtBoundary` on unscored lists whose `$bodySpan` contains a `Paragraph` or `blank_sep` token.
5. Handle separate-line cell prose before a scored `[[ul_]]`/`[[ol_]]` with `$cellListHasPara` inside `[[cell]]`/`[[hcell]]`.

## Verification
- 18 live-verified cases (`w112-rc254-01`..`w112-rc254-18`) captured on `https://sandbox-for-codex.wikidot.com` (Account B, authenticated AMC `list/ListPagesModule` with `separate="yes"` and `%%content%%`, `saved_source_matches=True` on 18/18).
- Verified offline via `conformance/refcorr254/verify_refcorr254.py` and full `scripts/run_conformance.py --jobs 16`.
