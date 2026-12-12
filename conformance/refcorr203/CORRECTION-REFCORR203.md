# REFCORR203 — Wave 82 Slot 2 (#472)

Live-verified fix for standalone `~~~~` / `~~~~<` / `~~~~>` clearfloat lines adjacent to scored `[[a_ ...]]...[[/a]]` anchors (including between scored `[[span_]]` and `[[a_]]` and nested scored anchors; `sandbox-for-codex.wikidot.com`, Account B, slugs `w82-s2-472-*`, 12/12 live-verified byte-exact against saved pages via authenticated AMC `list/ListPagesModule` `%%content%%` plus saved source verification, base `c0d445daa9f140ad55969fd8fbba1d5657463413`).

## Fix

- **#472 (`Anchor.php`)**: In `Text_Wiki_Parse_Anchor::parseAnchorElements()`, include clearfloat lines (`~{4,}[><]?`) alongside horizontal rules (`-{4,}`) in both `$prevIsBlock` checks (standard and nested scored anchors) and in the nested-anchor `$nextIsBlock` check, so `Anchor` (which runs before `Clearfloat`) preserves the newline boundary around standalone `~~~~`/`~~~~<`/`~~~~>` lines instead of gluing them onto scored `[[a_]]` tokens.

## Verification

- `conformance/refcorr203/verify_refcorr203.py`: 12/12 cases (1 correction, 8 variations, 3 controls), all 12 live-verified on `sandbox-for-codex.wikidot.com` with Account B.
