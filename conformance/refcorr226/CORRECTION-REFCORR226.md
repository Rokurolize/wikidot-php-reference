# REFCORR226: ExplicitList Boundary Parity for #571, #573, #576, #577, and #579

## Summary

Fixes five live-verified ExplicitList boundary parity bugs discovered in Wave 97 Slot 1 (Live Conformance Fuzzer #68):

- **#571:** Scored `[[ul_]]`/`[[ol_]]` immediately followed by a native markdown list (`* ` / `# `) now absorbs the leading separator newlines emitted before `List:bullet_list_start`/`List:number_list_start`, allowing inline formatting to cross from the scored explicit list into the native list (and across empty `[[ul_]][[/ul]]` bridges).
- **#573:** Uppercase scored `[[UL_]]`/`[[OL_]]` following a native markdown list now absorbs the trailing separator newlines after `bullet_list_end`/`number_list_end`, preventing blocked inline formatting and spurious `<br />` tags.
- **#576:** Nested scored `[[ul_]]`/`[[ol_]]` inside `[[li]]` following a native markdown list no longer emits `explicit_raw_nl` in `processBeforeNestedList()`, allowing inline formatting to cross into the nested scored list.
- **#577:** Indented scored `[[ul_]]`/`[[ol_]]` (leading horizontal spaces/tabs on the opener line) following a native markdown list now absorbs both the trailing newlines and leading indentation; additionally, indented unscored `[[ul]]` at EOF preserves its trailing `<br />` (`trim($lineLead) !== ''` guard on `$inlinePrev`).
- **#579:** Pipe-table rows (`|| ... ||`) immediately before a scored `[[ul_]]`/`[[ol_]]` (with no blank line in `[[li]]`) drop the separator newline without emitting `explicit_raw_nl`, allowing inline formatting to cross from pipe rows/tables into the scored explicit list.

## Provenance

- **Date:** 2026-12-13
- **Site:** `https://sandbox-for-codex.wikidot.com` (Account A, slugs `w97-s1-01`..`w97-s1-18`)
- **Capture method:** Authenticated AMC `list/ListPagesModule` (`%%content%%`) + `viewsource/ViewSourceModule` (`saved_source_matches=True` on 18/18 cases)
- **Cases:** 18 total (11 `correction`, 2 `variation`, 5 `control`), 18/18 matching live Wikidot after the fix.
