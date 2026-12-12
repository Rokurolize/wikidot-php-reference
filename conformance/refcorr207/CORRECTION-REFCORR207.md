# REFCORR207 — Wave 84 Slot 3 (#480)

Live-verified fix for scored `[[a_ ...]]...[[/a]]` following a block rule (`----`, `~~~~`, `+ Heading`, `> Blockquote`) with trailing text (`sandbox-for-codex.wikidot.com`, Account C, slugs `w84-s3-*`, 9/9 live-verified byte-exact against saved pages via authenticated AMC `list/ListPagesModule` `%%content%%` and `viewsource/ViewSourceModule` saved-source verification, base `ccde3f8a4d2d72b28c2a913b61b45e56d9d0fba0`).

## Fix

- **#480 (`Anchor.php`, `Paragraph.php`)**: In `Text_Wiki_Parse_Anchor::parseAnchorElements()`, mark `Anchor:start` with `scored_after_block => true` whenever a scored `[[a_ ...]]` immediately follows a block rule (`----`, `~~~~`, `+ Heading`, `> Blockquote`, where `$prevIsBlock` preserves the preceding newline so those downstream line-anchored rules still match). In `Text_Wiki_Parse_Paragraph::process()`, when a root run (outside `[[tab]]`/`[[collapsible]]`) starts with a scored `Anchor:start` carrying `scored_after_block`, return the run unwrapped so trailing text joined to the scored anchor stays bare just as on live Wikidot, while BOF scored anchors with trailing text and unscored `[[a]]` links continue to wrap in `<p>...</p>`.

## Verification

- `conformance/refcorr207/verify_refcorr207.py`: 9/9 cases (1 correction, 4 variations, 4 controls), all 9 live-verified on `sandbox-for-codex.wikidot.com` with Account C.
