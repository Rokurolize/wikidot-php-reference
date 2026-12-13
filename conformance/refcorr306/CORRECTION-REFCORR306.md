# CORRECTION-REFCORR306

Live-verified conformance suite for issues `#891` and `#892` discovered by Wave 202 Seeded Combinatorial Grammar Fuzzer #207 (`seed=207`, probes `f207-16` and `f207-24`).

## Issues Fixed

1. **`#891` (`Paragraph.php`)**: `Paragraph::runIsBlockLeadSegments()` now recognizes `Iframe` (`[[iframe ...]]`) as a visible pre-Paragraph inline lead token, preventing spurious `<p>...</p>` wrappers when an iframe leads into a block via `\` continuation or scored `[[span_]]`.
2. **`#892` (`Deflist.php`)**: `Deflist::parse()` now collapses `
+` between a `: ` deflist line ending in a scored `Anchor:end` token and an immediately following `Collapsible:start`, `Div:start`, or `Note:start` token before matching deflists, matching live Wikidot's `<dd>` block-opener swallowing (mirroring `Blockquote.php`'s REFCORR195 `#445` collapse).

## Verification

- All 16 cases (`rc306-01`..`rc306-16`) captured live on `https://sandbox-for-codex.wikidot.com` (Account B) via authenticated AMC `list/ListPagesModule` (`separate="yes"`, `%%content%%`) with `PageEditModule` textarea `saved_source_matches=True`.
- Verified offline by `conformance/refcorr306/verify_refcorr306.py`.
