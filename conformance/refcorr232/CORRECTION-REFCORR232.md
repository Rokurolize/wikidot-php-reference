# REFCORR232 — Consecutive & Standalone Alignment Closers Inside Open `[[span id="..."]]` / `[[size]]` (`#599`)

## Summary
Fixes GitHub issue `#599` in `text-wiki/Text/Wiki/Parse/Default/Divalign.php`.

## Root Cause
When consecutive alignment blocks (`[[=]]`, `[[<]]`, `[[>]]`, `[[==]]`) or a standalone alignment closer followed by a blank line (`\n\n`) sit inside an open `[[span]]` or `[[size]]`, live Wikidot's Stage 1 HTML wraps the paragraph run starting at `</div>` in `<p>...</p>` (e.g., `<p></div><br />\n<div style="text-align: right;"></p>`). When the enclosing `<span>` carries an `id` attribute, Stage 2 libtidy preserves the empty `<p><span id="u-..."></span></p>` where `<p>` opened — inside the closing alignment `<div>` immediately before `</div>`.

REFCORR230 (`#588`) previously split consecutive `Divalign:end\nDivalign:start` inside an open `[[size]]`/`[[span]]` with an explicit `Newline` token plus a blank line (`\n\n`) after `Divalign:end`, which moved `<p>` after `</div><br />` and misplaced `<p><span id="u-..."></span></p>` outside the preceding `</div>`.

## Fix
- Remove the `Divalign:end` + `Newline` + `\n\n` split from `Divalign::_scanDivalign()`.
- When `Divalign:end` inside an active `[[size]]`/`[[span]]` scope is followed by a blank line (`\n\n`) or immediately followed on the next line (`\n`) by another alignment block:
  - Prepend an empty `Size` atom before `Divalign:end` (`$endMode = 'size_atom'`) so `Paragraph` wraps the run starting at `</div>` in `<p>...</p>`, matching live Wikidot's Stage 1 HTML.
  - When the immediately following block is a segmented center `[[=]]` (where `Newline::_insertDivalignSegmentBreaks()` already injects two `<br />` tokens after `Divalign:start`), emit an empty unattributed `Span` pair plus `\n\n` before `Divalign:end` (`$endMode = 'empty_p'`) so Stage 2 Tidy places `<p><span id="u-..."></span></p>` inside the closing `<div>` without doubling the `<br />` pair in the following center `<div>`.

## Verification
- 13/13 live-verified cases on `https://sandbox-for-codex.wikidot.com` (Account B, slugs `w99-s2-01`..`w99-s2-13`, `saved_source_matches=True`): 8/8 witnesses/variations fixed, 5/5 controls preserved.
- Full offline conformance suite: 221/221 PASS (`OFFLINE_LOCK=1 WIKIDOT_LIVE_DISABLED=1 python3 scripts/run_conformance.py --jobs 16`).
