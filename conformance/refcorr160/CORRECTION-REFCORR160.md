# REFCORR160 — Footnoteblock trailing whitespace, Raw discarded-span closer length, and Tableadv trailing scored cells/rows

Live-backed parity fixes for `Rokurolize/wikidot-php-reference#319` (`Raw`), `#326` (`Tableadv`), the `Footnoteblock` half of `#317`, and the `Tableadv` half of `#320`, verified against saved-page captures on `sandbox-for-codex.wikidot.com` (`w51-s2-min-01`, `w51-s2-min-04`, `w51-s2-min-05`, `w51-s2-min-07`, `w51-s2-min-14`, `w52-s2-ctrl-01`, `w52-s2-ctrl-02`, `w52-s2-ctrl-03`).

## Changes

- `text-wiki/Text/Wiki/Parse/Default/Footnoteblock.php`: Consume optional trailing horizontal whitespace `[ \t]*` before EOL/EOF on the `[[footnoteblock ...]]` line so `Newline` does not emit a spurious trailing `<br />` at EOF (`w51-s2-min-01`) or `<p><br /></p>` when empty.
- `text-wiki/Text/Wiki/Parse/Default/Raw.php`: When discarding a `@@...@<...>@...@@` span, advance only past the 2-byte closing `@@` (`$close + 2`) rather than the entire `$closeRun`, preserving surplus `@` bytes as literal text (failing `(?<!@)`) while allowing a final `@` that opens a complete same-line `@<...>@` to tokenize as an angle raw (`w51-s2-min-04`, `w51-s2-min-05`).
- `text-wiki/Text/Wiki/Parse/Default/Tableadv.php`: Accept trailing literal cell residuals ending in `[[/cell]]`/`[[/hcell]]` (such as `[[cell_]]b[[/cell]]`) inside a valid row so they remain in `<tr>` for Stage 2 foster-parenting rather than triggering cross-row merging (`w51-s2-min-14`, `w52-s2-ctrl-02`), and peel trailing invalid `[[row]]` blocks whose bodies end in `[[/cell]]`/`[[/hcell]]` into the trailing gap so they foster-parent before `<table>` (`w51-s2-min-07`, `w52-s2-ctrl-01`, `w52-s2-ctrl-03`).
- `conformance/refcorr148/verify_refcorr148.py` & `conformance/refcorr153/verify_refcorr153.py`: Reconcile the two offline-guessed controls (`ctrl-invalid-trailing-row-stays-literal` and `ctrl-i289-trailing-valid-row-with-scored-cell-stays-literal`) superseded by live captures `w52-s2-ctrl-03` and `w52-s2-ctrl-01`, leaving historical JSON/JSONL untouched.

## Deferred to Slot 3 (`ExplicitListParser.php`)

- `#317` (`w51-s2-min-02` remaining `<br />` inside `<li style="list-style: none">` from trailing space after `[[ul_]]`), `#318` (`w51-s2-min-03` trailing `<br />` after `[[/ul]]` before `Footnoteitem:end`), and `#320` (`w51-s2-min-06` blank-line collapse between `[[/li]]` and `[[li_ class="i"]]` before `Url` runs; `Url.php` itself matches live Wikidot as confirmed by `refcorr137`).
