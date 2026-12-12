# REFCORR247 — Fix ExplicitList live-parity issues #659, #660, #661

## Issues Fixed
- **#659**: Scored `[[ul_]]`/`[[ol_]]` inside unscored `[[div]]` immediately before `[[/div]]` containing `[[table]]...[[/table]]` + single-newline trailing text wrapped the trailing text in `<p>tail<br /></p>` locally instead of keeping it bare (`tail<br /></li>`).
- **#660**: Crossed `[[div_]]`/`[[div]]` + `[[ol]]`/`[[ul]]` with `[[li_]][[div]]d[[/div]]\n[[/li]]` (newline between `Div:end` and literal `[[/li]]`) skipped `explicit_none_item` wrapping and treated the trailing unmatched `[[/div]]` after `[[/ol]]`/`[[/ul]]` as a matched `Div` closer, emitting a spurious `<br />` before `[[/div]]`.
- **#661**: Mixed-case scored `[[UL_]]`/`[[OL_]]` with valid `[[li]]a[[/li]]` followed by literal `[[LI_]]b[[/lI]]` (verified fixed by `#662`'s removal of the `empty($has_li)` gate), plus unscored `[[UL]]` at EOF emitting a duplicate trailing `<br />` when `$out` already ended with `\n`.

## Changes
In `text-wiki/Text/Wiki/Internal/ExplicitListParser.php`:
1. Set `no_li_root = true` when a root scored `[[ul_]]`/`[[ol_]]` inside an unscored `[[div]]` immediately precedes `Div:end` and contains `[[table]]...[[/table]]` followed by a single-newline tail (not a blank-line paragraph).
2. Allow whitespace/newlines between a stray `Div:end` token and literal `[[/li]]` when deciding `$akNone`, record `'ak_none' => $akNone` in `explicitBlocks`, and check `Div` depth up to `$afterEnd` (not `$beforeSpan`) for a following `[[/div]]` on `ak_none` lists so an already-closed unmatched `[[/div]]` is treated as literal text.
3. Guard the EOF uppercase trailing-break fallback (`$eofUpper`) with `substr($out, -1) !== "\n"` (and the `$pos >= $srcLen` branch with `substr($chunk, -1) !== "\n"`) so unscored `[[UL]]` with a trailing newline does not emit a duplicate `<br />`.

## Verification
- 16 live-verified cases (`rc247-01`..`rc247-16`) captured on `https://sandbox-for-codex.wikidot.com` (`w107-rc247-01`..`w107-rc247-16`, Account A, `saved_source_matches=True` on 16/16).
- Verified offline via `conformance/refcorr247/verify_refcorr247.py` and full `scripts/run_conformance.py --jobs 16`.
