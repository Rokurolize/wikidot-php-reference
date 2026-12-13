# REFCORR286 — Scored `[[a_]]` × Blockquote Depth-Jump & Cross-Boundary Live-Parity Fixes (#809, #810)

## Issues Fixed
- **#809 (`text-wiki/Text/Wiki/Parse/Default/Anchor.php` + `Paragraph.php`)**: When a scored `[[a_ ...]]...[[/a]]` opens at the start of a `>+ ` blockquote line and spans across a `>+ ` depth transition (`>` → `>>`, `>>` → `>`, `>` → `>>>`), register its start token in `scored_anchor_starts` so `Paragraph::process()` leaves the opening segment bare (no `<p>` wrapper) and Stage 2 libtidy closes `<a>` before the nested `<blockquote>` rather than duplicating `<a>` into it.
- **#810 (`text-wiki/Text/Wiki/Parse/Default/Anchor.php`)**: When a scored `[[a_ ...]]...[[/a]]` opens outside a blockquote and closes inline at the end of a `>+ ` blockquote line (`$endsInBqLine`), do not consume the trailing newline before a following non-blockquote line (preventing it from being pulled into `<blockquote>`), while still deferring `$bqScoredJoin` when followed by a same-depth `>+ ` continuation line.

## Live-Verification Provenance
- **Account**: Account B (`https://sandbox-for-codex.wikidot.com`, slugs `w144-fix809-01`..`w144-fix809-14`)
- **Method**: Authenticated AMC `list/ListPagesModule` (`separate="yes"`, `%%content%%`) + `PageEditModule` textarea verification (`14/14 saved_source_matches=True`)
- **Date**: 2026-12-13
- **Cases**: 14 (`rc286-01`..`rc286-14`) covering `>`→`>>`, `>`→`>>` + `> tail`, `>>`→`>`, `>`→`>>>`, prefix-text / unscored `[[a]]` / `[[span_]]` controls, `#810` single-line/multi-line/depth-2/blank-line/continuation-`> q2`/unscored controls, and `refcorr181` (`#404`) regression guard.
