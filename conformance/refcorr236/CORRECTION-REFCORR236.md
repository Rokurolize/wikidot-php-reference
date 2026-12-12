# REFCORR236: Wave 100 Slot 3 Live-Parity Fixes (#612, #613, #614, #615, #619, #620, #621)

- **Base commit**: `a954f4be8d0556b27bb2f33e7563058d16c0d2ab`
- **Live provenance**: `https://sandbox-for-codex.wikidot.com` (Account C, slugs `w100-s3-01`..`w100-s3-18`, 2026-12-13, authenticated AMC `list/ListPagesModule` `%%content%%` + `saved_source_matches=True`)
- **Modified parser files**:
  - `text-wiki/Text/Wiki/Parse/Default/Anchor.php`
  - `text-wiki/Text/Wiki/Parse/Default/Paragraph.php`

## Fixed Issues

1. **#612 (`Anchor.php`)**: Preserve trailing newline in intermediate scored consumed parts when the part ends with a block line (`+ heading`, `----`, `~~~~`, `> quote`) in 3-deep nested anchors (`[[a]]`/`[[a_]]` -> `[[a_]]` -> `[[a]]`).
2. **#613 (`Anchor.php`)**: For unscored outer `[[a]]` wrapping nested scored `[[a_]]` before block or early-tokenized (`Code`/`Math`/`Html`) tails, preserve leading newlines before early-tokenized placeholders and unset `scored_anchors[$lastSegEndTok]` so the preceding anchor run wraps in `<p>...</p>` (and `[[html]]` + trailing text stays separate).
3. **#614 (`Anchor.php`)**: For split unscored `[[a]]` -> `[[a]]` whose consumed tail ends with an early-tokenized `Math` placeholder (`

`) before a single `
` + non-block text after outer `[[/a]]`, emit a `Newline` token (`<p><br />
Text</p>`).
4. **#615 (`Anchor.php`)**: Recognize `[[toc]]` and `[[f<toc]]`/`[[f>toc]]` as block lines in `$consumedStartsBlock` and the scored consumed-tail trailing-newline guard so `[[toc]]` is parsed and no spurious `<p><br /></p>` is emitted before following headings.
5. **#619 (`Anchor.php`)**: Extend `$nextUnscoredBeforeBlock` to recognize early-tokenized `Code`/`Math`/`Html` placeholders after nested unscored `[[a]]` inside heading-leading `[[a_]]` so the empty outer `<a href="..."></a>` is preserved.
6. **#620 (`Paragraph.php`)**: In `collectScopedScoredAnchors()`, include `Blockquote` (`start`) and unscored `Div` (`start`) in `$bareFollowingBlocks` so inline text + scored `[[a_]]` before inner `[[div]]` or `>` blockquote inside unscored `[[div]]` stays bare.
7. **#621 (`Anchor.php`)**: Guard the `#603` post-outer `Newline` emission when a block line (`----`, `~~~~`, `+ heading`, `> quote`, or block tag) follows the outer `[[/a]]` after a block-ending consumed tail.
