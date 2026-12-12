# REFCORR206 — Wave 84 Slot 2 (#478, #481, #482, #483)

Live-verified fixes for four ExplicitList boundary and pipe-table interactions (`sandbox-for-codex.wikidot.com`, Account B, slugs `w84-s2-206-*`, 16/16 live-verified byte-exact against saved pages via authenticated AMC `list/ListPagesModule` `%%content%%` plus saved source verification, base `ccde3f8a4d2d72b28c2a913b61b45e56d9d0fba0`).

## Fixes

- **#478 (`ExplicitListParser.php`)**: In `finalizeExplicitListBoundaries()`, when a scored `[[ul_]]`/`[[ol_]]` immediately follows a `Size:start` token across newline(s), strip the separator newline(s) so `Newline` + `Paragraph` do not emit a spurious `<p><span ...><br /></span></p>` before `<ul>`/`<ol>`.
- **#481 (`ExplicitListParser.php`)**: In `finalizeExplicitListBoundaries()`, when a scored `[[ul_]]`/`[[ol_]]` is followed by a blank line and a pipe-table row (`||`), collapse the blank line instead of preserving a literal `\n` (embedding the list as a middle `<td>` cell when joined to a preceding pipe-table row, or leaving `|| ... ||` literal when standalone, while keeping unscored `[[ul]]`/`[[ol]]` REFCORR135/#238 intact).
- **#482 (`ExplicitListParser.php`)**: In `finalizeExplicitListBoundaries()`, when a scored `[[ul_]]`/`[[ol_]]` with a preceding prose lead (`$scoredLeadNoLiRoot`) is followed by trailing horizontal whitespace before newline(s) and trailing prose, unset `no_li_root` so `Paragraph` wraps the preceding prose lead in `<p>...</p>`.
- **#483 (`ExplicitListParser.php`)**: In `formatLiChunk()`, preserve `\n\n` before and `\n` after a downstream pipe-table segment (`|| ... ||`) following a native `*`/`#` list inside `[[li]]`, so `Table::parse()` renders `<table class="wiki-content-table">` instead of wrapping it in `<p>|| ... ||</p>`.

## Verification

- `conformance/refcorr206/verify_refcorr206.py`: 16/16 cases (4 corrections, 8 variations, 4 controls), all 16 live-verified on `sandbox-for-codex.wikidot.com` with Account B.
