# REFCORR222 — Live-Parity Fixes for #548, #549, #550, #551, #552, #554, and #555

Wave 95 Slot 3 fixes seven live-verified divergences in `Anchor.php`, `Div.php`, and `Paragraph.php` against `sandbox-for-codex.wikidot.com` (Account C, slugs `w95-s3-01`..`w95-s3-21`, authenticated AMC `list/ListPagesModule` `%%content%%` with `saved_source_matches=True`).

## Fixes

- **#548 (`Anchor.php`)**: In 3+ deep nested anchors (`[[a_]] -> [[a_]] -> [[a]]`), strip the trailing `\n` before an intermediate `[[/a]]` closing an intermediate scored `[[a_]]` so adjacent tail text joins onto the same line.
- **#549 (`Anchor.php`)**: When a scored `[[a_]]` wrapping an unscored `[[a]]...[[/a]]` ends its consumed tail with a blank line (`\n\n`), leave `\n\n` intact so `Paragraph` splits into `<p>` blocks; preserve a single following `\n` before non-`[[a_]]` text as `<br />\n`, and use `\z` on the preceding-newline strip regex so `\n\n\n` before a following scored `[[a_]]` is not partially consumed.
- **#550 (`Anchor.php`)**: Only strip the trailing `\n` before the first `[[/a]]` of a split nested anchor when the outer anchor itself is scored; an unscored outer `[[a]]` wrapping a scored inner `[[a_]]` preserves the inner trailing `<br />`.
- **#551 (`Div.php`)**: Reject a nested inline `[[div]]`/`[[div_]]` opener inside an already-open div (`$openDepth > 0`) when its DOTALL scan terminates on `[[/div]]\n`, allowing the enclosing div to close on that `[[/div]]`; strip standalone `Comment`-token-only gap lines between consecutive `[[div]]` blocks so `Newline` does not emit a spurious `<br />`.
- **#552 (`Anchor.php`)**: Allow trailing horizontal spaces and/or `Comment` tokens after a trailing `\n` inside scored `[[a_]]` before `[[/a]]` to enter the trailing-break strip loop.
- **#554 (`Paragraph.php`)**: Track unscored `[[div]]` depth in `collectScopedScoredAnchors()` so multi-paragraph scored `[[a_]]` blocks inside unscored `[[div]]` containers retain `<p>` wrapping on their closing paragraph.
- **#555 (`Anchor.php`)**: Strip trailing comment-only lines (`\n` + `Comment` tokens) before scored `[[a_]]` so preceding newline stripping reaches the actual preceding non-comment line (matching live Wikidot's `[[div_]]` DOTALL opener swallowing across empty comment lines).

## Verification

- 21/21 cases in `conformance/refcorr222` live-verified on `sandbox-for-codex.wikidot.com` (Account C, `saved_source_matches=True`) with 100% parity.
- `verify_refcorr222.py` confirms SHA-256 pins, captures provenance, current renders, `after-render.jsonl`, and `before-render.jsonl` replay.
