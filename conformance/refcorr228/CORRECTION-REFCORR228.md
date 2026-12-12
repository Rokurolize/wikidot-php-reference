# REFCORR228 — Live-Parity Fixes for #569, #570, #572, #574, #575, #578, and #580

Wave 97 Slot 3 fixes seven live-verified divergences in `Anchor.php` and `Paragraph.php` against `sandbox-for-codex.wikidot.com` (Account C, slugs `w97-s3-01`..`w97-s3-20`, authenticated AMC `list/ListPagesModule` `%%content%%` + `#page-content` with `saved_source_matches=True`).

## Fixes

- **#569 (`Anchor.php`)**: In 3+ deep nested anchors, when an intermediate `[[/a]]` closes a scored `[[a_]]`, strip the leading single `
` of the next consumed tail part, and preserve a trailing single `
` at EOF as a `Newline` token when outer and inner anchors are unscored.
- **#570 (`Anchor.php`)**: In 3+ deep nested anchors, when an intermediate `[[/a]]` closes an unscored `[[a]]` between two single newlines, emit a `Newline` token so the newlines render as `<br />
<br />
` instead of fusing into `

` and emit the outer scored closer so `Paragraph` keeps the run bare.
- **#572 (`Anchor.php`)**: When a split scored `[[a_]]` starts with a `+` heading immediately followed by a nested scored `[[a_]]`, emit an empty outer `<a></a>` after the heading before opening the inner `<a>`.
- **#574 (`Anchor.php`)**: In split scored `[[a_]]` segments, preserve a single leading newline before `----` (`Horiz`) and `~~~~` (`Clearfloat`) lines so they parse as block elements rather than literal text.
- **#575 (`Paragraph.php`)**: Generalize `collectScopedScoredAnchors()`'s orphaned scored-anchor exemption inside unscored `[[div]]` from `Horiz` alone to block elements (`Horiz`, `Clearfloat`, `Heading`, `Code`, `Math`), keeping the preceding inline run bare while still wrapping in `<p>` before `[[/div]]`.
- **#578 (`Anchor.php`)**: When a split scored `[[a_]]`'s consumed tail ends with a block line (`+` heading, `> ` blockquote, `----`, `~~~~`), preserve its trailing newline and emit an outer `scored_bq_wrap` closer so the following line stays bare on a new line instead of merging into the heading.
- **#580 (`Anchor.php`)**: Do not treat closing `[[/note]]` as a block opener in the split nested anchor `$nextIsBlock` check, so a trailing newline before `[[/note]]` inside an invalidated `[[note]]...[[/note]]` is stripped cleanly.

## Verification

- 20/20 cases in `conformance/refcorr228` (9 corrections + 8 variations + 3 controls) live-verified on `sandbox-for-codex.wikidot.com` (Account C, `saved_source_matches=True`) with 100% parity.
- `verify_refcorr228.py` confirms SHA-256 pins, captures provenance, current renders, `after-render.jsonl`, and `before-render.jsonl` replay.
