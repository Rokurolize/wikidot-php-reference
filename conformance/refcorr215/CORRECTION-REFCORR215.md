# REFCORR215: Scored `[[span_]]` Deflist trailing break collapse, adjacent space-separated `[[span_]]` break collapse, and indented edge Comment stripping (#521, #522, #518)

## Issues Fixed

- `Rokurolize/wikidot-php-reference#521`: Single-line scored `[[span_]]` ending a `: ` Deflist line collapses its trailing `\n` / `\n\n` on live Wikidot (including the `Prefilter` EOF newline when standalone), preserving only `$tokenBoundary` (an already-tokenized non-Blockquote-start boundary such as a batch wrapper marker) or trailing horizontal whitespace before `\n`. Live Account B captures `w90-s2-01`, `w90-s2-02`, `w90-s2-05`, and `w90-s2-15` directly disprove and supersede the synthetic `p19_full_live_case`, `p19_deflist_eof`, `p19_deflist_two_items`, and `p19_deflist_then_para` pins in `conformance/refcorr102` and `ak016_ctrl_deflist_two_items` in `conformance/refcorr114`.
- `Rokurolize/wikidot-php-reference#522`: Trailing spaces after a scored `[[span_]]` before `\n[[span_]]` or `\n\n[[span_]]` (`[[span_]]c[[/span]]   \n[[span_]]d[[/span]]` and `[[span_]]e[[/span]]   \n\n[[span_]]f[[/span]]`) collapse the line break into a space on live (`<span>c</span> <span>d</span>` and `<span>e</span> <span>f</span>`). Previously `tokenizeScoredSpansEarly()` consumed the preserved `$trailRaw` and advanced `$cursor` past it, preventing the next `[[span_]]` from seeing it as `$leadRaw`.
- `Rokurolize/wikidot-php-reference#518` (`Span.php` half): Indented standalone `[!-- ... --]` comment lines at the start or end of a scored `[[span_]]` left empty-rendering `Comment` tokens whose adjacent newlines rendered spurious `<br />` tags locally (`<span><br />\ns<br /></span>` vs live `<span>s</span>`).

## Fix Summary

All parser changes live in `text-wiki/Text/Wiki/Parse/Default/Span.php`:

1. In `replaceScoredSpanEarly()`, drop `$nextIsDeflistLine` and `$trailHasBlankLine` and gate `: ` Deflist lines on `$tokenBoundary` (`$afterOffset < strlen($source) && $source[$afterOffset] === $this->wiki->delim && !$afterIsBqStart`) rather than `$listLineBoundary` so EOF `: [[span_]]...[[/span]]` also collapses the `Prefilter` trailing newline (`#521`), and update the superseded pins in `conformance/refcorr102` and `conformance/refcorr114`.
2. In `tokenizeScoredSpansEarly()`, when `!$trailCollapsedHere && $trailRaw !== ''`, strip `$trailRaw` from the emitted chunk and set `$cursor = $pair['close_end']` so an immediately following `[[span_]]` sees the whitespace run as `$leadRaw` and collapses any break while keeping horizontal space (`#522`).
3. In `replaceScoredSpanEarly()`, strip leading and trailing empty-rendering `Comment` tokens and their adjacent `[\r\n]+` at the edges of scored `[[span_]]` bodies (`#518`).

## Provenance & Verification

- 14/14 cases (5 corrections, 6 variations, 3 controls) plus standalone `p19_full_live_case` (`w90-s2-15`) live-verified on `sandbox-for-codex.wikidot.com` via Account B (`w90-s2-01`..`w90-s2-15`) using authenticated AMC `list/ListPagesModule` `%%content%%` with `saved_source_matches=True`.
- Verified offline via `conformance/refcorr215/verify_refcorr215.py` including temporary replay against `Span.php.before-refcorr215`.
