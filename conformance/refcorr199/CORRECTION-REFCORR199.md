# CORRECTION-REFCORR199: Wave 80 Slot 1 live-parity fixes (#460, #461)

REFCORR199 resolves two live-verified `Tableadv::process()` divergences filed from Wave 79 Slot 6 differential fuzzing (`seed=7906`) against `sandbox-for-codex.wikidot.com` (`Rokurolize/wikidot-php-reference#460` witness `w79-s6-min-1` and `Rokurolize/wikidot-php-reference#461` witness `w79-s6-min-2`), backed by 14 live-verified saved-page captures (`w80-s1-01` through `w80-s1-14` via Account A authenticated AMC `list/ListPagesModule` `%%content%%` + saved-source verification) and an offline self-contained verifier.

## Summary of fixes

- `#460` (`text-wiki/Text/Wiki/Parse/Default/Tableadv.php`): Accept trailing cell/row closer runs (`[[/cell]]`/`[[/hcell]]` followed by `[[/row]]`, repeatable) in `$gap` after the final matched `[[row]]...[[/row]]` when an unclosed nested `[[table]]` (or nested `[[row]]`/`[[cell]]`) inside a cell lets the non-greedy row/cell regexes close on the inner `[[/cell]][[/row]]`. Preserving the normalized `$gap` inside the table token stream lets Stage 2 Tidy foster-parent the stray closers before `<table>`, matching live Wikidot across `[[cell]]`, `[[hcell]]`, no-inner-table, inline-closer, and multi-row variations while keeping trailing `[[/row]]`-only (`w80-s1-06`), trailing `[[/cell]]`-only (`w80-s1-07`), and properly closed nested tables (`w80-s1-08`) intact.
- `#461` (`text-wiki/Text/Wiki/Parse/Default/Tableadv.php`): In the duplicate plain `[[table]]` opener branch, emit `"

"` before the outer literal `[[/table]]` closer only when `$inner` ends directly at the inner table end token (`$this->wiki->delim`). When trailing content or newlines follow the inner `[[/table]]` before the outer `[[/table]]`, preserve the authored boundary so trailing text stays in the same `<p>` (`w80-s1-09` through `w80-s1-12`), while blank-line separation (`w80-s1-13`) and closer-only newlines (`w80-s1-14`) continue to split paragraphs identically to live Wikidot.
