# REFCORR283 — Blockquote Scored `[[a_]]` After Deflist / `[[span_]]`-Joined List Live-Parity Fix (#802)

## Issue Fixed
- **#802 (`text-wiki/Text/Wiki/Parse/Default/Blockquote.php`)**: Generalize the REFCORR195 (`#445`) post-`parent::parse()` newline collapse between a line ending in a scored `<Anchor_end>` (`[[a_]]`) and an immediately following `<Blockquote_start>` so it triggers not only for lines already starting with `[ \t]*[*#]+ ` during `Blockquote::parse()`, but also for Deflist (`: `) lines and for lines that will be joined onto a preceding native List (`*`/`#`) or Deflist (`: `) item by intervening scored `[[span_]]` tags (which run after `Blockquote`).

## Live-Verification Provenance
- **Account**: Account B (`https://sandbox-for-codex.wikidot.com`, slugs `w143-fix802-01`..`w143-fix802-14`)
- **Method**: Authenticated AMC `list/ListPagesModule` (`separate="yes"`, `%%content%%`) + `PageEditModule` textarea verification (`14/14 saved_source_matches=True`)
- **Date**: 2026-12-13
- **Cases**: 14 (`rc283-01`..`rc283-14`) covering Deflist + `[[a_]]` + `> Q1`, inline Deflist `[[a_]]`, `*`/`#`/Deflist + single/chained/inline `[[span_]]` + `[[a_]]` + `> Q1`, exact Fuzzer #159 `w142-f159-23` repro, blank-line controls, unscored `[[a]]`/`[[span]]` controls, and `refcorr236` (`#620`) `[[div]]` regression guard.
