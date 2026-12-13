# REFCORR281 — Anchor Invalid-Named Pass-Order Live-Parity Fix (#792)

## Issue Fixed
- **#792 (`text-wiki/Text/Wiki/Parse/Default/Anchor.php`)**: Stop eagerly tokenizing invalid-name `[[# ...]]` constructs as `invalid_named` (`[<a href="javascript:;">...</a>]`) during `Anchor::parseNamedAnchors()` at pass 32. On live Wikidot, invalid-name `[[# ...]]` stays literal during the `Anchor` pass so downstream rules (`Anchor` `[[a]]` elements, `Div`, `Span` at pass 41, `Size` at pass 45, `Colortext`, `Deflist`, and left-to-right `Url` described links at pass 63) see the raw bracket text in their natural pass order, with `Url` natively rendering surviving `[# ...]` pseudo-links as `<a href="javascript:;">...</a>`.

## Live-Verification Provenance
- **Account**: Account B (`https://sandbox-for-codex.wikidot.com`, slugs `w139-fix792-01`..`w139-fix792-14`)
- **Method**: Authenticated AMC `list/ListPagesModule` (`separate="yes"`, `%%content%%`) + `PageEditModule` textarea verification (`14/14 saved_source_matches=True`)
- **Date**: 2026-12-13
- **Cases**: 14 (`rc281-01`..`rc281-14`) covering `[[span]]`, `[[a]]`, `[[size]]`, `[[div]]`, `##color|...##`, inline formatting/`Raw`/`Comment` inside invalid `[[# ...]]`, earlier relative/absolute/unmatched-tag described `Url` interactions, Fuzzer #151 ZWSP repro, and regression guards for valid named anchors, REFCORR93 (`Deflist`), REFCORR95 (`[[#  spaced  ]]`), and REFCORR249 (`[[# a b]]]`).
