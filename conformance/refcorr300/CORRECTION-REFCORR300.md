# REFCORR300 — Blockquote × Scored `[[a_]]` × Deflist / List / Note / Tableadv (`#868`, `#869`, `#870`, `#871`)

## Root Causes & Fixes

1. **`#868` (`Blockquote.php`)**: Extended the `bq_scored_join` newline-stripping check from `||` pipe-table lines to also cover `: term : ` deflist lines and `*`/`#` native list lines so continuation `> next` joins inside `<dd>`/`<li>` before `Deflist`/`List` runs (matching `[[span_]]` and live Wikidot).
2. **`#869` (`Anchor.php`)**: Removed the `> ||` gate on the `/^\n(?!>)/` exit guard so any `> ` blockquote line ending in scored `[[a_]]` followed by a non-`>` line closes the blockquote cleanly instead of pulling the following line into the blockquote.
3. **`#870` (`Blockquote.php`)**: Removed `[[note]]` openers from `$prevIsBlock` (keeping `[[/note]]`) so a scored `[[a_]]` on the next `> ` line joins onto `[[note]]` and collapses its opener newline, leaving `[[note]]...[[/note]]` literal (matching REFCORR216 `#520` and live Wikidot).
4. **`#871` (`Tableadv.php`)**: In `clearPrecedingScoredAnchor()`, preserved `$this->wiki->vars['scored_anchors'][$endTok]` when the scored `[[a_]]` is the very first item immediately following `<Blockquote:start>\n\n` before `> [[table]]`, keeping `<a>` bare inside `<blockquote>` while preserving `<p>` wrapping when preceded by text (`rc300-15`) or at top level (`rc300-16`).

## Verification

- 16 live-verified cases (`w185-rc300-01` through `w185-rc300-16`) captured on `https://sandbox-for-codex.wikidot.com` (Account B, `saved_source_matches=True`).
- `python3 conformance/refcorr300/verify_refcorr300.py`: 16/16 PASS.
