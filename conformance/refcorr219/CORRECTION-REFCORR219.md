# REFCORR219 — Scored `[[a_]]` Split Nested Anchor Trailing Break and Swallowed Scored `[[a_]]` Start in Unscored `[[div]]` (#533, #534)

- **Date:** 2026-12-13
- **Base commit:** `34a06ae2191f3c5c6f374fc7e67bb9d1ad6930dd`
- **Issues:** `Rokurolize/wikidot-php-reference#533`, `Rokurolize/wikidot-php-reference#534`
- **Touched PHP files:** `text-wiki/Text/Wiki/Parse/Default/Anchor.php`, `text-wiki/Text/Wiki/Parse/Default/Paragraph.php`
- **Live provenance:** 14/14 cases live-verified on `sandbox-for-codex.wikidot.com` (`w93-s3-01`..`w93-s3-14`, Account C, `saved_source_matches=True`).

## Root Causes and Fixes

1. **Issue #533 (`Anchor::parseAnchorElements()`):** When a scored `[[a_]]` splits around a nested unscored `[[a]]...[[/a]]` and has non-whitespace tail text before a newline and the outer `[[/a]]` closer, live Wikidot preserves that trailing newline as a `<br />` (`Newline` token) across every following context (next `[[a_]]`, plain text, blank line, EOF, or a closing `[[/div]]`), rather than stripping it. When there is no tail text before the outer `[[/a]]` (`$emitConsumed === ''`) and another scored `[[a_]]` immediately follows on the next line, advance past the intervening single newline so the next scored `[[a_]]` joins without a spurious `<br />` while keeping REFCORR158 `#307`/`#309` boundaries intact.
2. **Issue #534 (`Paragraph::parse()` and `Paragraph::collectScopedScoredAnchors()`):** Run `collectScopedScoredAnchors()` whenever `$this->wiki->vars['scored_anchors']` is non-empty (not only when `Tabview`/`Collapsible` is present), and mark any scored-anchor `end` token whose matching `start` token is no longer present in `$this->wiki->source` (for example, because an unscored `[[div]]`'s DOTALL opener swallowed the scored `[[a_]]` start token) as scoped so `Paragraph::process()` does not suppress `<p>...</p>` wrapping on the remaining body.
