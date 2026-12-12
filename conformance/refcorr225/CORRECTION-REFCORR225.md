# REFCORR225 — Live-Parity Fixes for #561, #562, #563, and #564

Wave 96 Slot 3 fixes four live-verified divergences in `Anchor.php` and `Paragraph.php` against `sandbox-for-codex.wikidot.com` (Account C, slugs `w96-s3-01`..`w96-s3-16`, authenticated AMC `list/ListPagesModule` `%%content%%` + `#page-content` with `saved_source_matches=True`).

## Fixes

- **#561 (`Anchor.php`)**: In split nested anchors, strip 1–2 trailing newlines from a segment preceding a nested scored `[[a_]]` (unless ending in a block line), strip 1–2 leading newlines from `$emitConsumed` after a scored inner `[[a_]]`'s `[[/a]]` before non-block tail text, and strip a single leading newline from `$emitConsumed` when an outer scored `[[a_]]` wraps an unscored inner `[[a]]`.
- **#562 (`Anchor.php`)**: In split scored `[[a_]]` segments, preserve a single leading newline before a `+` heading or `> ` blockquote line (matching the single-anchor path) and register the segment start token with `scored_bq_wrap` in `scored_anchors` so `Heading`/`Blockquote` match while keeping any trailing nested unscored `[[a]]` wrapped in `<p>`.
- **#563 (`Anchor.php`)**: Suppress leading inner horizontal whitespace hoisting on a scored `[[a_]]` immediately following a scored `Anchor` end token (whether joined across a collapsed line break or adjacent on the same line).
- **#564 (`Anchor.php`, `Paragraph.php`)**:
  - Fix the trailing comment-only line strip regex in `Anchor.php` to match one trailing line at a time so a preceding non-comment token (such as `Raw`) no longer prevents stripping the trailing newline before `[[/a]]`.
  - In `Paragraph.php` `collectScopedScoredAnchors()`, keep an orphaned scored anchor end token inside an unscored `[[div]]` out of `scopedScoredAnchors` when immediately followed by a `Horiz` (`----`) token so the preceding inline run stays bare as on live Wikidot.

## Verification

- 16/16 cases in `conformance/refcorr225` (4 corrections + 10 variations + 2 controls) live-verified on `sandbox-for-codex.wikidot.com` (Account C, `saved_source_matches=True`) with 100% parity.
- `verify_refcorr225.py` confirms SHA-256 pins, captures provenance, current renders, `after-render.jsonl`, and `before-render.jsonl` replay.
