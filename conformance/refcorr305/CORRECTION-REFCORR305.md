# CORRECTION-REFCORR305

Live-verified conformance suite for issue `#889` discovered by Wave 199 Seeded Combinatorial Grammar Fuzzer #205 (`seed=205`, probe `f205-18`).

## Issue Fixed

- **`#889` (`Paragraph.php`)**: In `Paragraph::runIsBlockLeadSegments()`, when a scored `[[span_]]` (or inline lead run) before a block (`[[code]]`, `[[div]]`, `[[note]]`, `>`, etc.) contained only pre-Paragraph inline content tokens such as non-whitespace `Raw` (`@<...>@` / `@@...@@`), `Date` (`[[date ...]]`), or `Button` (`[[button ...]]`) with no literal text segments, `$seenLead` remained `false`, causing `Paragraph::process()` to wrap the run in a spurious `<p>...</p>`. `runIsBlockLeadSegments()` now recognizes non-whitespace `Raw`, `Date`, and `Button` tokens as visible inline lead content.

## Verification

- All 14 cases (`rc305-01`..`rc305-14`) captured live on `https://sandbox-for-codex.wikidot.com` (Account B) via authenticated AMC `list/ListPagesModule` (`separate="yes"`, `%%content%%`) with `PageEditModule` textarea `saved_source_matches=True`.
- Verified offline by `conformance/refcorr305/verify_refcorr305.py`.
