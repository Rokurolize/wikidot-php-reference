# REFCORR273 — Span Scored Single-Trailing-Space Live-Parity Fix (#761)

## Issue Fixed
- **#761 (`text-wiki/Text/Wiki/Parse/Default/Span.php`, `text-wiki/Text/Wiki/Parse/Default/Paragraph.php`)**: Require at least one character after whitespace in scored `[[span_...]]` opener regexes (`(?:\s.[^\]]*)?`), matching unscored `[[span(\s.[^\]]*)?]]` and live Wikidot. Previously both `Span::tokenizeScoredSpansEarly()` and the `Paragraph::tokenizeScoredSpans()` fallback used `(?:\s[^\]]*)?`, causing `[[span_ ]]b[[/span]]` (single trailing space) to render as `<span>b</span>` instead of staying literal `<p>[[span_ ]]b[[/span]]</p>`.

## Live-Verification Provenance
- **Account**: Account B (`https://sandbox-for-codex.wikidot.com`, slugs `w130-fix761-01`..`w130-fix761-14`)
- **Method**: Authenticated AMC `list/ListPagesModule` (`separate="yes"`, `%%content%%`) + `PageEditModule` textarea verification (`14/14 saved_source_matches=True`)
- **Date**: 2026-12-13
- **Cases**: 14 (`rc273-01`..`rc273-14`) covering single/double space, tab, newline/space combinations, attributed scored spans, unscored comparisons, nested/sibling interactions, and paragraph/line-break boundaries.
