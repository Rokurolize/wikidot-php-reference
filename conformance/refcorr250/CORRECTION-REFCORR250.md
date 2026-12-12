# REFCORR250 — Fix ExplicitList live-parity issues #669, #670, #671, #672

## Issues Fixed
- **#669**: After a flattened uppercase `[[UL_]]`/`[[UL]]`/`[[OL_]]` inside an enclosing `[[ol]]`/`[[ul]]` item swallows its closer (`flatten_tail`), a following `[[li]]...[[/li]]` (with or without an intervening unclosed `[[ul]]`/`[[ol]]`) was opened as a separate `<li>` instead of staying literal inside the prior `<li>`.
- **#670**: Swallowing the closer of a flattened uppercase `[[UL_]]`/`[[UL]]`/`[[OL_]]` left the immediately following newline unconsumed, emitting a spurious `<br />` before trailing text (e.g. `<li>in<br />\nafter<br /></li>` instead of `<li>inafter<br /></li>`).
- **#671**: `$closeUpperAsSibling` closed a scored uppercase `[[Ul_]]`/`[[Ol_]]` inside `[[div_]]`/`[[div]]` as a sibling list before a blank line and another explicit list instead of keeping it unclosed so the following list nests inside `<li>a`.
- **#672**: `in_span` stayed latched after a crossed `[[span_]]`/`[[span]]` closed inside the first `[[li]]`, causing a blank line in a later `[[li]]` to emit `<br /><br /><p>c</p>` instead of `<li>bc</li>`; additionally, a scored list with a blank-line `[[li]]` under a still-open `[[span_]]` omitted `<p>` around the leading span prose and wrapped the trailing segment in `<p>`.

## Changes
In `text-wiki/Text/Wiki/Internal/ExplicitListParser.php`:
1. Track `flatten_li_depth` while `flatten_tail` is active so nested `[[li]]...[[/li]]` pairs inside a flattened outer item tail remain literal until the outer `[[/li]]` closes `flatten_tail`.
2. Consume a single immediately following `\n` when swallowing a flattened `[[/ul]]`/`[[/ol]]` closer.
3. Require `empty($stack[$foundIdx]['in_div'])` in `$closeUpperAsSibling`.
4. Re-check live `Span`/`Size` open depth at `[[/li]]` (`$liOpenSpan`/`$liOpenSize`), record `scored_li_had_blank` even when inside an open span, keep the last blank-line segment bare after `<br /><br />` inside a scored list under an open `Span` (preserving `Size` behavior from `REFCORR159`), and emit `\n\n` before the list when `scored_li_had_blank` is set under a `Span` that remains open past `[[/ul]]`/`[[/ol]]`.

## Verification
- 16 live-verified cases (`w111-rc250-01`..`w111-rc250-16`) captured on `https://sandbox-for-codex.wikidot.com` (Account A, `saved_source_matches=True` on 16/16).
- Verified offline via `conformance/refcorr250/verify_refcorr250.py` and full `scripts/run_conformance.py --jobs 16`.
