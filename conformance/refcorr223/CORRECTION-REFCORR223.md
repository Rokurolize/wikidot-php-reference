# REFCORR223: Scored Explicit List Following Native Markdown List (#565)

## Summary

Fixes issue #565 discovered during Wave 96 Slot 1 (Live Conformance Fuzzer #65). When a native markdown list (`* ` or `# `) is followed by a scored explicit list (`[[ul_]]` or `[[ol_]]`) whose `[[li]]` items contain no blank-line paragraph split (`scored_li_had_blank` is false), live Wikidot collapses the separator newlines emitted after `bullet_list_end` / `number_list_end` so downstream inline formatting rules (`**`, `//`, `__`, `--`, `^^`, `,,`, `{{}}`) can match across the native-to-scored-explicit-list boundary.

## Mechanism

In `Text_Wiki_Internal_ExplicitListParser::finalizeExplicitListBoundaries()`, scored `[[ul_]]` / `[[ol_]]` blocks already compute `$leadSepLen` for preceding horizontal whitespace and newlines (`/[ \t]*\n(?:[ \t]*\n)*$/`). Adding a guard mirroring the `REFCORR206 (#478)` `Size:start` absorption—when `$scored && empty($info['scored_li_had_blank'])` and `$prevLine` ends with `List:bullet_list_end` or `List:number_list_end`—strips `$leadSepLen` before `explicit_list_start`. Unscored `[[ul]]` / `[[ol]]` blocks (`rc223-13`, `rc223-14`) and scored lists with internal blank lines in `[[li]]` (`rc223-10`) retain the `\n\n` boundary and remain unchanged.

## Provenance

- **Date:** 2026-12-13
- **Site:** `https://sandbox-for-codex.wikidot.com` (Account A, slugs `w96-s1-01`..`w96-s1-14`)
- **Capture method:** Authenticated AMC `list/ListPagesModule` (`%%content%%`) + `viewsource/ViewSourceModule` (`saved_source_matches=True` on 14/14 cases)
- **Cases:** 14 total (6 `correction`, 6 `variation`, 2 `control`), 14/14 matching live Wikidot after the fix (11/14 differed before, 3/14 controls/boundaries matched before and after).
