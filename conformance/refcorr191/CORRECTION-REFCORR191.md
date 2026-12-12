# REFCORR191 — Issue #426 (`Stage2Purifier::redistributeAnchorAcrossOpaqueConstructs`)

## Cause

`Text_Wiki_Internal_Stage2Purifier::redistributeAnchorAcrossOpaqueConstructs()` previously ran an unconditional regex `preg_replace('/(<a\b[^>]*>)(\s+)(<div class="code">)/', '$3$1$2', $html)` introduced in `REFCORR61` to mimic live `libtidy` reopening an anchor across a preceding paragraph close (`</a></p>`) when unscored `[[a]]` wraps `[[code]]`. When scored `[[a_]]` wraps `[[code]]` without a preceding paragraph (at root, inside `[[collapsible]]`, with `style="display: contents"`, with trailing text, with a blank line, or after a paragraph ending in a different link), Stage 1 emits a fresh `<a ...>\n<div class="code">`, and the unconditional swap erroneously moved `<a ...></a>` inside `<div class="code">` instead of letting `libtidy` close `<a ...></a>` immediately before `<div class="code">` as live Wikidot does.

## Fix

Restrict the `<div class="code">` anchor-move rewrite in `text-wiki/Text/Wiki/Internal/Stage2Purifier.php` so it fires only when the `<a ...>` immediately preceding `<div class="code">` repeats the exact opening tag (`(?<atag><a\b[^>]*>)` / `(?P=atag)`) closed at the end of the immediately preceding `<p>...</a></p>` (with optional whitespace and `<p>` between them).

## Verification

Live-verified on `sandbox-for-codex.wikidot.com` (Account C, AMC `list/ListPagesModule` `%%content%%` + saved-source verification, 2026-12-12) across 9 cases: 2 witness corrections (`w73-s7-min-06`, `w73-s7-min-07`), 4 mechanism variations (`w74-s4-426-v1`, `w74-s4-426-v2`, `w74-s4-426-v3`, `w74-s4-426-v6`), and 3 non-regression controls (`w74-s4-426-c1`, `w74-s4-426-c2`, `w74-s4-426-c3`).
