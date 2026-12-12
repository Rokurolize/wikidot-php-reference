# REFCORR233 — Live-Parity Fixes for #589 and #600–#606

Wave 99 Slot 3 fixes eight live-verified divergences in `Anchor.php` and `Paragraph.php` against `sandbox-for-codex.wikidot.com` (Account C, slugs `w99-s3-01`..`w99-s3-18`, authenticated AMC `list/ListPagesModule` `%%content%%` + `edit/PageEditModule` `saved_source_matches=True`).

## Fixes

- **#589 (`Paragraph.php`)**: In `runIsBlockLeadSegments()`, allow depth-0 inline text between chained native `*` / `#` lists (such as `[[UL_]]**a[[/ul]]\n* b**\n[[OL_]]^^c[[/ol]]\n# d^^`) to act as the lead-in for the next native list rather than forcing `<p>` wrapping, while still returning `false` when trailing prose remains after the final native list.
- **#600 (`Paragraph.php`)**: Extend `collectScopedScoredAnchors()`'s `$bareFollowingBlocks` exemption inside unscored `[[div]]` to cover `Note` (`start`), `Toc`, and scored `Div` (`[[div_]]` `start`) blocks in addition to `Horiz`, `Clearfloat`, `Heading`, `Code`, and `Math`.
- **#601 (`Anchor.php`)**: In 3+ deep nested anchors where an intermediate unscored `[[/a]]` follows a block line (`+` heading, `----`, `~~~~`, `> ` quote), keep that block line's trailing `\n` intact instead of replacing it with a `Newline` token inside the heading, emitting a `Newline` token after it only when the next part begins with non-block text.
- **#602 (`Anchor.php`)**: When an unscored outer `[[a]]` wraps a scored inner `[[a_]]` whose consumed tail ends with a block line, unregister the inner scored closing token (so the preceding anchor run wraps in `<p>`) and emit an outer `scored_bq_wrap` closing token after the consumed tail (so post-outer text stays bare).
- **#603 (`Anchor.php`)**: When a split unscored `[[a]] -> [[a]]` has a consumed tail ending with a block line (`----`, `~~~~`, `+` heading, `> ` quote) before the outer `[[/a]]`, preserve its trailing `\n` so the block matches and emit the post-closer newline as a `Newline` token.
- **#604 (`Anchor.php`)**: Emit the empty outer `<a></a>` after a `+` heading inside a split scored `[[a_]]` also when the nested anchor is unscored `[[a]]` and kept bare before a block line.
- **#605 (`Anchor.php`)**: Do not emit a `Newline` token after a block-ending consumed tail of a split scored `[[a_]] -> [[a]]` when the line after the outer `[[/a]]` starts a block (`----`, `+` heading, `~~~~`, `> `, or block tag).
- **#606 (`Anchor.php`)**: Strip leading newlines before early-tokenized `Code`, `Math`, or `Html` placeholders in the consumed tail of a split scored `[[a_]] -> [[a]]` so `[[code]]`/`[[math]]` keep the anchor run bare and `[[html]]` glues directly onto `</a>` inside the same `<p>`.

## Verification

- 18/18 cases in `conformance/refcorr233` (12 corrections + 5 variations + 1 control) live-verified on `sandbox-for-codex.wikidot.com` (Account C, `saved_source_matches=True`) with 100% parity.
- `verify_refcorr233.py` confirms SHA-256 pins, captures provenance, current renders, `after-render.jsonl`, and `before-render.jsonl` replay.
