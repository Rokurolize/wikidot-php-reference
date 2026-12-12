# REFCORR252 — Fix Anchor/Divalign (#676) and Paragraph scoped scored-anchor (#677) live-parity issues

## Issues Fixed
- **#676**: `Text_Wiki_Parse_Anchor::parseAnchorElements()` included `=|>|<|==` in `$nextIsBlock`, preserving trailing `\n{1,2}` after scored `[[a_ ...]]...[[/a]]` before Divalign openers (`[[=]]`, `[[<]]`, `[[>]]`, `[[==]]`) instead of stripping the newline(s) and leaving the alignment tags literal as live Wikidot does.
- **#677**: `Text_Wiki_Parse_Paragraph::collectScopedScoredAnchors()` unconditionally added scored anchors inside `[[collapsible]]` and `[[tab]]` to `$this->scopedScoredAnchors` even when `$scoredBeforeBlock[$lit]` was true, producing a spurious `<p>` wrapper before bare blocks such as `----` and `[[div]]`.

## Changes
- `text-wiki/Text/Wiki/Parse/Default/Anchor.php`: Removed `=|>|<|==` from the scored-anchor `$nextIsBlock` lookahead regex (lines 673 and 871) so scored `[[a_]]` strips intervening `\n{1,2}` before Divalign openers.
- `text-wiki/Text/Wiki/Parse/Default/Paragraph.php`: Honored `empty($scoredBeforeBlock[$lit])` uniformly in `collectScopedScoredAnchors()` across `[[tab]]`, `[[collapsible]]`, unscored `[[div]]`, and `Divalign` scopes.

## Verification
- 16 live-verified cases (`w111-rc252-01`..`w111-rc252-16`) captured on `https://sandbox-for-codex.wikidot.com` (Account B, authenticated AMC `list/ListPagesModule` with `separate="yes"` and `%%content%%`, `saved_source_matches=True` on 16/16).
- Verified offline via `conformance/refcorr252/verify_refcorr252.py` and full `scripts/run_conformance.py --jobs 16`.
