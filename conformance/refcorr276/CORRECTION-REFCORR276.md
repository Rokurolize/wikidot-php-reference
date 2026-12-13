# REFCORR276 — Anchor Opener Whitespace Grammar Live-Parity Fix (#769)

## Issue Fixed
- **#769 (`text-wiki/Text/Wiki/Parse/Default/Anchor.php`)**: Align `[[a...]]` / `[[a_...]]` opener regexes (`$pattern`, `$openerPattern`, `$anchorTagPattern`, and companion `[[a_...]]` lookaheads) from `(?:\s+([^\s\]][^\]]*))?` to `(?:\s(.[^\]]*))?` (matching `Span.php` and live Wikidot). Previously, unattributed `[[a  ]]`, `[[a_  ]]`, `[[a \n]]`, `[[a_ \n]]`, `[[a\t]]`, and `[[a_\t]]` were wrongly rejected as literal text, whereas live Wikidot parses 2+ whitespace chars (including tab expanded to 4 spaces) as `<a href="">...</a>` while keeping single-whitespace `[[a ]]`, `[[a_ ]]`, `[[a\n]]`, and `[[a_\n]]` literal.

## Live-Verification Provenance
- **Account**: Account B (`https://sandbox-for-codex.wikidot.com`, slugs `w132-fix769-01`..`w132-fix769-14`)
- **Method**: Authenticated AMC `list/ListPagesModule` (`separate="yes"`, `%%content%%`) + `PageEditModule` textarea verification (`14/14 saved_source_matches=True`)
- **Date**: 2026-12-13
- **Cases**: 14 (`rc276-01`..`rc276-14`) covering unscored/scored double-space, space+newline, tab, single-space/single-newline literal controls, double-space + `href`, sibling mixes, and nested invalid-inside-valid interactions.
