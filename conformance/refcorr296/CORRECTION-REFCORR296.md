# REFCORR296 — Tableadv Inline-Token Foster Gaps, Nested Mid-Text Stray Closers, & Button `set_tags` Parity (#855, #856, #857)

## Root Causes & Fixes

1. **`#855` (`text-wiki/Text/Wiki/Internal/TableadvHelper.php` — `isTrailingContainerAndCellRowClosers()`)**:
   - Allowed paired inline tokens (`Span`, `Anchor`, `Size`, `Color`, `Strong`, `Emphasis`, `Underline`, `Tt`, `Del`, `Superscript`, `Subscript`) and self-contained inline tokens (`Button`, `Mathinline`, `Date`, `Footnote`, `Raw`, `Literal`, `Url`, `Wikilink`, `Interwiki`) in the trailing foster-parented `$gap` before `[[/cell]]\s*[[/row]]` without flagging `$hasInvalidToken = true`, while continuing to reject block container start tokens (e.g. `Div:start`).

2. **`#856` (`text-wiki/Text/Wiki/Parse/Default/Tableadv.php` — `maskParsedNestedTables()`)**:
   - Generalized `$strayCloserRe` to match the first stray `[[/cell]]`/`[[/hcell]]` before an inner `rowEnd` token even when intervening non-token text separates it from a subsequent stray closer (`[[/cell]]\nMidBetween\n\n[[/cell]]`), and stripped a single leading `\n` immediately after the exposed stray closer regardless of whether the next token is another closer or intervening text.

3. **`#857` (`text-wiki/Text/Wiki/Parse/Default/Button.php` — `process()`)**:
   - Checked `strtolower($rawType) === 'set-tags'` BEFORE normalizing `_` to `-`, matching live Wikidot where positional `+/-` tag-modifier parsing applies only to hyphenated `set-tags` (and `SET-TAGS`), while `set_tags +tag text="..."` emits `<div class="error-block">You need to set text for set-tags button.</div>`.

## Live Verification

- **Site**: `https://sandbox-for-codex.wikidot.com` (Account C, slugs `w173-rc296-01`..`w173-rc296-14`)
- **Cases**: 14/14 `saved_source_matches=True`, 14/14 normalized live-HTML parity PASS (`rc296-01`..`rc296-05` for `#855`, `rc296-06`..`rc296-09` for `#856`, `rc296-10`..`rc296-14` for `#857`).
