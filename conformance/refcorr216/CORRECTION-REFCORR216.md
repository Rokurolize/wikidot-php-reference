# REFCORR216 — Scored `[[div_]]`/`[[a_]]` Indented Comments, Empty `@@@@` Space Preservation, and Invalidated `[[note]]` After `[[a_]]` (#517, #518 Anchor side, #519, #520)

- **Date:** 2026-12-12
- **Base commit:** `1e51ed0a6e4ed6822076ad44fca268eab1e3a4d7`
- **Issues:** `Rokurolize/wikidot-php-reference#517`, `#519`, `#520`, and `Anchor.php` side of `#518`
- **Touched PHP files:** `text-wiki/Text/Wiki/Parse/Default/Div.php`, `text-wiki/Text/Wiki/Parse/Default/Anchor.php`
- **Live provenance:** 16/16 cases live-verified on `sandbox-for-codex.wikidot.com` (`w90-s3-01`..`w90-s3-16`, Account C, `saved_source_matches=True`).

## Root Causes and Fixes

1. **Issue #517 (`Div::process()`):** Extend leading/trailing stripping in scored `[[div_]]` to remove lines consisting solely of horizontal whitespace and/or empty-rendering `Comment` tokens (covering trailing indented comments, leading indented comments with trailing spaces, and multiple comments on one indented line) while keeping unscored `[[div]]` and mid-body comments unchanged.
2. **Issue #518 (`Anchor::parseAnchorElements()`, Anchor side):** Strip leading and trailing lines consisting solely of horizontal whitespace and/or `Comment` tokens inside scored `[[a_]]` so indented standalone `[!-- ... --]` lines do not emit spurious `<br />` tags.
3. **Issue #519 (`Anchor::parseAnchorElements()`):** Replace a leading empty non-angle `Raw` token (`@@@@`) followed by horizontal space inside scored `[[a_]]` with an empty `<span style="white-space: pre-wrap;"></span>` `Span` pair (matching live Stage 1 output) so `Tighten` does not strip it and Stage 2 `libtidy` preserves the leading space after block elements (`[[note]]`, `[[div]]`) while still trimming it at BOF.
4. **Issue #520 (`Anchor::parseAnchorElements()`):** Only treat a following `[[note]]` line as `$nextIsBlock` when it actually forms a `Note` block (`[[note]]\n` with a matching `[[/note]]` and not immediately followed by scored `[[a_]]`/`[[span_]]` that collapses its opener newline).
