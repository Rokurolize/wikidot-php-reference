# REFCORR299 — `Anchor.php` Blockquote Scored-Join Literal `>` & Multi-Blank `>` Lines (`#865`, `#866`)

## Root Causes & Fix

In `text-wiki/Text/Wiki/Parse/Default/Anchor.php`:
1. **`#865`**: The `$bqScoredJoin` continuation regex used `(?!>)` after `>+ `, which rejected same-depth blockquote lines whose content began with literal `>` (e.g., `> > deep`, `>> > literal`, `> >> literal2`), leaving a spurious `<br />`. Because the space after `>+` already distinguishes same-depth literal `>` from a deeper `>>` prefix, removing `(?!>)` fixes `#865` while preserving `>>` depth-up behavior.
2. **`#866`**: The `$bqScoredJoin` regex previously handled only 0–1 blank `>` lines (and only after `> ||`). Allowing `(?:>+ [\t]*\n)*` (zero or more blank same-depth `>` / `> ` lines) unifies the branch and matches live Wikidot's `Blockquote` blank-line collapsing for 2+ blank `>` lines across both `> ||` pipe-table blockquotes and plain blockquotes (`rc299-06`..`09`, `rc299-11`).

## Verification

- 12 live-verified cases (`w183-rc299-01` through `w183-rc299-12`) captured on `https://sandbox-for-codex.wikidot.com` (Account B, `saved_source_matches=True`).
- `python3 conformance/refcorr299/verify_refcorr299.py`: 12/12 PASS.
