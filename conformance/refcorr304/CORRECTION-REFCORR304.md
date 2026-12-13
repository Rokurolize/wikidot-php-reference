# CORRECTION-REFCORR304

Live-verified conformance suite for issues `#886` and `#887` discovered by Wave 196 Seeded Combinatorial Grammar Fuzzer #203 (`seed=203`, probe `f203-29`).

## Issues Fixed

1. **`#886` (`Blockquote.php`)**: Multiline scored `[[a_]]` opened and closed on `>+ ` blockquote lines (depth 1, depth 2, multi-line body, blank `> ` line) emitted spurious leading/trailing `<br />` inside `<a>...</a>` because `Anchor` runs before `Blockquote` and preserves newlines around `>+ ` prefixes. `Blockquote::process()` now strips the leading newline immediately after a scored `Anchor:start` token (before non-block content on the same level) and the trailing newline immediately before a scored `Anchor:end` token (after non-block content on the same level).
2. **`#887` (`Anchor.php`)**: Scored `[[a_]]` on a `>+ ` blockquote line followed by a malformed `>text` line (no space after `>`) collapsed the newline and leaked `&gt;text` into the blockquote because neither `$nextIsBlock` nor the `^
(?!>)` blockquote-exit guard matched `>text`. `Anchor::parseAnchorElements()` now treats any `
` after a blockquote-line scored `[[a_]]` as a blockquote line boundary (`$nextIsBlock = true`) and skips dropped malformed `>+[^ >
][^
]*
` lines when checking for same-depth `bq_scored_join` continuations.

## Verification

- All 14 cases (`rc304-01`..`rc304-14`) captured live on `https://sandbox-for-codex.wikidot.com` (Account B) via authenticated AMC `list/ListPagesModule` (`separate="yes"`, `%%content%%`) with `PageEditModule` textarea `saved_source_matches=True`.
- Verified offline by `conformance/refcorr304/verify_refcorr304.py`.
