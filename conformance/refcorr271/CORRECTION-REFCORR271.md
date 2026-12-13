# REFCORR271: `Anchor.php` Sibling-Anchor Unification (#749-#752)

- **Date**: 2026-12-13
- **Issues**: `Rokurolize/wikidot-php-reference#749`, `#750`, `#751`, `#752`
- **Live Verification**: 18/18 cases captured on `https://sandbox-for-codex.wikidot.com` (`w127-fix749-01`..`w127-fix749-18`, Account C, authenticated AMC `list/ListPagesModule` `separate=yes` `%%content%%`, `saved_source_matches=true`).

## Root Causes & Fixes (`text-wiki/Text/Wiki/Parse/Default/Anchor.php`)
1. **#749** (`rc271-01`..`04`): Restricted the non-recursive lookahead fallback (`$balancedMode = false`) to `$closeCount === 0` so consecutive outer `[[a]]` blocks with unclosed inner openers do not steal the next outer block's closer, and simplified mid-paragraph single-closer splitting from `($numInner === 1 && $closeCount === 1)` to `$closeCount === 1`.
2. **#750** (`rc271-05`..`10`): Expanded pass > 0 `scored_anchors` block-boundary registration to include `[[collapsible]]`, `[[note]]`, and `~~~~` (while excluding `[[div]]`), and guarded with `empty($inBqLine)` so `> [[/a]]` / `>> [[/a]]` inside blockquotes preserves `<p>` wrapping.
3. **#751** (`rc271-11`..`14`): Added `: term : ` definition-list lines to `$inListLine` (preventing pass > 0 from fusing `
: Term2 : Def2` onto the first `<dd>`) and excluded `: term : ` lines from `$matchHasSiblings` `<br />` emission before `

`.
4. **#752** (`rc271-15`..`18`):
   - Preserved explicit ` _\n` break syntax before outer `[[/a]]` by stripping ` _\n` (3 bytes) when emitting the `Newline` token.
   - Consumed the post-closer single `\n` when an unscored outer `[[a]]` sibling tail ends with a scored `[[a_]] + \n`, avoiding double `<br />`.
   - Restricted pass > 0 trailing-`\n` consumption to a single `\n` (`/^\n(?=[^\n])/s`) so blank lines (`\n\nNext`) are never collapsed.
