# REFCORR255 — Fix Paragraph collectScopedScoredAnchors Collapsible bare-block parity (#692)

## Issue Fixed
- **#692**: A scored `[[a_]]` inside `[[tab]]` immediately before `[[collapsible]]` (across a single newline or a blank line) received a spurious `<p><a href="#x">x</a></p>` wrapper instead of staying bare (`<div id="wiki-tab-0-0"><a href="#x">x</a>\n<div class="collapsible-block">...`).

## Change
In `text-wiki/Text/Wiki/Parse/Default/Paragraph.php` (`collectScopedScoredAnchors()`):
- Added `'Collapsible' => true` to `$bareFollowingBlocks` and checked `$nextTok[1]['type'] === 'start'` alongside `'Note'`, `'Div'`, and `'Blockquote'`.

## Verification
- 18 live-verified cases (`w113-rc255-01`..`w113-rc255-18`) captured on `https://sandbox-for-codex.wikidot.com` (Account A, `saved_source_matches=True` on 18/18), covering `#692` witnesses plus all sibling block-start rules (`[[note]]`, `[[code]]`, `[[table]]`, `[[ul]]`, `[[=]]`, `[[div]]`, `[[div_]]`, `[[tabview]]`, `----`, `+* H`, `> q`, `* item`, `|| a || b ||`) and a prose-paragraph control.
- Verified offline via `conformance/refcorr255/verify_refcorr255.py` and full `scripts/run_conformance.py --jobs 16`.
