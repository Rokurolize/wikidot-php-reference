# REFCORR231 — Live-Parity Fixes for #594 and #595

Wave 98 Slot 3 fixes two live-verified divergences in `Anchor.php` and `Paragraph.php` against `sandbox-for-codex.wikidot.com` (Account C, slugs `w98-s3-01`..`w98-s3-14`, authenticated AMC `list/ListPagesModule` `%%content%%` + `edit/PageEditModule` `saved_source_matches=True`).

## Fixes

- **#594 (`Anchor.php`)**: When a scored `[[a_]]` splits around a nested unscored `[[a]]...[[/a]]` and the consumed tail begins with a line-anchored block (`+` heading, `----`, `~~~~`, `> ` blockquote, or block tag), preserve the leading newline after the inner `[[/a]]` so downstream block rules still match, register the inner unscored closing token in `scored_anchors` so `Paragraph` keeps the preceding split-anchor run bare, and preserve a trailing newline after a block line without converting it into a `<br />` inside the heading (converting a single newline immediately after the outer `[[/a]]` into a `Newline` token so a following text line renders as `<p><br />\nText</p>`).
- **#595 (`Paragraph.php`)**: Generalize `collectScopedScoredAnchors()` so any scored `[[a_]]` closing token inside an unscored `[[div]]` (whether orphaned by an unscored `[[div]]` opener or intact after inline text) immediately followed by a block element (`Horiz`, `Clearfloat`, `Heading` including `start-notoc`, `Code`, or `Math`) keeps the preceding inline run bare directly inside `<div>...` rather than wrapping it in `<p>...</p>`.

## Verification

- 14/14 cases in `conformance/refcorr231` (5 corrections + 7 variations + 2 controls) live-verified on `sandbox-for-codex.wikidot.com` (Account C, `saved_source_matches=True`) with 100% parity.
- `verify_refcorr231.py` confirms SHA-256 pins, captures provenance, current renders, `after-render.jsonl`, and `before-render.jsonl` replay.
