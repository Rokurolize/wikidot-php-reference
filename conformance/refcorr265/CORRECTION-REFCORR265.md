# REFCORR265: Scored `[[span_]]` Before `[[table]]` and `[[ul]]` (#724)

- **Date**: 2026-12-13
- **Issue**: `Rokurolize/wikidot-php-reference#724`
- **Live Verification**: 16/16 cases captured on `https://sandbox-for-codex.wikidot.com` (`w118-fix724-01`..`w118-fix724-16`, Account B, authenticated AMC `list/ListPagesModule` `separate=yes` `%%content%%`, `saved_source_matches=true`).

## Root Cause
1. When a scored `[[span_ ...]]...[[/span]]` precedes `[[table]]` (same line, single newline, or blank line), `Text_Wiki_Parse_Span::tokenizeScoredSpansEarly()` collapses the line break so the `Span` pair is immediately glued to `Tableadv:start`. `Text_Wiki_Parse_Paragraph::isolateAdvancedTableBoundaries()` then inserted `\n\n` before `Tableadv:start`, turning the scored span into a standalone run whose `<p>` wrapper `Paragraph::process()` suppressed — whereas live Wikidot wraps it in `<p><span ...>...</span></p>` before `<table>`.
2. Conversely, when an unscoped scored `[[span_ ...]]...[[/span]]` is glued directly before an explicit `[[ul]]`/`[[ol]]` (`List:explicit_list_start`), live Wikidot leaves `<span ...>...</span>` bare before `<ul>` (matching REFCORR259/#705 for scored `[[a_]]`).

## Fix
In `text-wiki/Text/Wiki/Parse/Default/Paragraph.php`:
- In `isolateAdvancedTableBoundaries()`, when `Tableadv:start` is split off from a non-empty same-line prefix starting with a scored `Span` token, mark that token in `$this->scopedScoredSpans` so `Paragraph::process()` wraps it in `<p>...</p>`.
- In `process()`, add `runIsScoredSpanBeforeExplicitList()` so a standalone unscoped scored `[[span_]]` directly preceding `List:explicit_list_start` (with no trailing text after `explicit_list_end`) stays bare.
