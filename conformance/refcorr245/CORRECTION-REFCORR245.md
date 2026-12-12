# REFCORR245 — Anchor / Break: preserve trailing ` _\n` line breaks before and inside scored `[[a_]]`

## Issue Fixed
- **#654**: `Anchor / Newline: trailing " _\n" before scored [[a_]] stays literal " _" instead of <br />\n`

## Root Cause
In `Text_Wiki`, `Anchor` parses before `Break` (`'/ _\n/'`). When `Text_Wiki_Parse_Anchor::parseAnchorElements()` strips preceding `\n{1,2}` before a scored `[[a_]]` (or trailing `\n` before `[[/a]]` inside a scored `[[a_]]`), stripping the newline removed the `\n` from a trailing ` _\n` explicit line break before `Break` could match it, leaving a literal ` _` instead of emitting a `Break` (`<br />\n`) token.

## Fix
In `text-wiki/Text/Wiki/Parse/Default/Anchor.php`:
- When stripping preceding `\n{1,2}` before a scored `[[a_]]` (both single-anchor and nested-anchor paths) or before a nested scored `[[a_]]` segment, match `/ _(\n{1,2})\z/s` first and replace it with `$this->wiki->addToken('Break', array('trim_preceding_space' => true))`.
- When stripping trailing newlines before `[[/a]]` inside a scored `[[a_]]` (single-anchor and split-nested paths), detect trailing ` _` immediately before the stripped newline and replace it with the same `Break` token.

## Verification
- 14 live-verified cases (`rc245-01`..`rc245-14`) captured on `https://sandbox-for-codex.wikidot.com` (`w104-rc245-01`..`w104-rc245-14`, `saved_source_matches=True` on 14/14), covering bare/href/paragraph/blank-line/double-space/nested/inside-body/inline-formatter witnesses plus unscored `[[a]]`, `[[span_]]`, `[[div_]]`, and no-space `before_` controls.
- Verified offline via `conformance/refcorr245/verify_refcorr245.py` and full `scripts/run_conformance.py --jobs 16`.
