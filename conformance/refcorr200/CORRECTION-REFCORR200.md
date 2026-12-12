# REFCORR200 — Wave 80 Slot 2 (#462)

Live-verified fix for scored `[[a_ ...]]...[[/a]]` anchors followed by trailing horizontal whitespace at EOF (`sandbox-for-codex.wikidot.com`, Account B, slugs `w80-s2-462-*`, 12/12 live-verified byte-exact against saved pages via authenticated AMC `list/ListPagesModule` `%%content%%` plus saved source readback, base `ffd5f196822e0cc5fe7599237c3eb643aca2e0cf`).

## Fix

- **#462 (`Anchor.php`)**: In `Text_Wiki_Parse_Anchor::parseAnchorElements()`, when a scored `[[a_ ...]]...[[/a]]` closer is followed by trailing horizontal whitespace up to EOF (`[ \t]+\n*\z`), consume the trailing whitespace (and EOF newlines outside `> ` blockquote lines, while preserving the trailing newline for `Blockquote` inside `> ` lines) and set `$scoredCollapsedTrailBreak = true` outside blockquotes. Because live Wikidot trims trailing whitespace at EOF on save, this leaves EOF scored anchors unwrapped (matching live `<a href="#e">body</a>`, `Lead<a href="#e">body</a>`, and `<blockquote><a href="#e">body</a></blockquote>`) while keeping mid-document trailing spaces before `\nAfter` or `\n\nAfter`, unscored `[[a]]`, and `[[collapsible]]`-scoped anchors unchanged.

## Verification

- `conformance/refcorr200/verify_refcorr200.py`: 12/12 cases (2 corrections, 6 variations, 4 controls), all 12 live-verified on `sandbox-for-codex.wikidot.com` with Account B.
