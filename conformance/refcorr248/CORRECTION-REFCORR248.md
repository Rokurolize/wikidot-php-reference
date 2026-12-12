# CORRECTION-REFCORR248: Tableadv interior empty/invalid row live-parity fix (#663)

REFCORR248 resolves the live-verified `Tableadv::process()` parity divergence filed from Wave 107 Live Conformance Fuzzer #97 against `https://sandbox-for-codex.wikidot.com` (`#663`, witnesses `w107-f97-19` and `w107-f97-min-02`). All 14 cases (`rc248-01`..`rc248-14`, slugs `w107-rc248-01`..`w107-rc248-14`) were live-captured on Account C via authenticated AMC `list/ListPagesModule` (`separate="yes"`, `%%content%%`) with `saved_source_matches=True` verified via `viewsource/ViewSourceModule`.

## Summary of fix (`text-wiki/Text/Wiki/Parse/Default/Tableadv.php`)

- `#663`: Require the final remaining `[[row]]...[[/row]]` block (after peeling any trailing cell-closer-terminated invalid rows per REFCORR160) to be valid, preserve leading invalid-row backtracking when `$head !== ''` (REFCORR148 `#271`), and drop any interior invalid `[[row]]...[[/row]]` blocks between valid rows from `$rows` so they fall into the inter-row `$gap` and get foster-parented before `<table>` by Stage 2 libtidy instead of rejecting the entire `[[table]]` (or swallowing preceding valid rows on attributed `[[table ...]]`).
