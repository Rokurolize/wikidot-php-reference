# REFCORR266: Outer `[[a]]`/`[[a_]]` with Sibling Inner `[[a]]` Pairs (#728)

- **Date**: 2026-12-13
- **Issue**: `Rokurolize/wikidot-php-reference#728`
- **Live Verification**: 16/16 cases captured on `https://sandbox-for-codex.wikidot.com` (`w121-fix728-01`..`w121-fix728-16`, Account C, authenticated AMC `list/ListPagesModule` `separate=yes` `%%content%%`, `saved_source_matches=true`).

## Root Cause
In `text-wiki/Text/Wiki/Parse/Default/Anchor.php` (`parseAnchorElements()`), the lookahead scanning `$restAfter` for matching outer `[[/a]]` closers broke immediately whenever `preg_match($openerPattern, $cm[1])` matched a second sibling inner `[[a...]]` opener. That caused `$closeCount` to remain `0`, leaving the first inner `[[a...]]` literal and stranding the outer `[[/a]]` closer as literal text.

## Fix
1. Track balanced nested `[[a...]]` / `[[/a]]` depth in the `$restAfter` lookahead so sibling inner anchor pairs are skipped when locating the matching outer `[[/a]]` closer(s), without affecting unclosed-outer negative controls.
2. When any sibling inner anchors were traversed inside `$consumedParts`, run a follow-up pass of `parseAnchorElements()` (bounded to 16 passes) to parse the sibling inner anchors cleanly.
3. Preserve trailing `\n` -> `<br />` before an outer unscored `[[/a]]` at EOF when `$matchHasSiblings` is true (matching `$numParts >= 2`).
