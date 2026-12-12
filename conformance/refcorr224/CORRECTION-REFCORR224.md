# REFCORR224 — Size/Deflist `" : "` Split (#559) & Newline-Separated Nested `[[size]]` Wrapping `[[collapsible]]` (#560)

## Summary

REFCORR224 closes two live-Wikidot parity issues discovered in Live Conformance Fuzzer #66 (`Rokurolize/wikidot-php-reference` `0b84bf749e532c821dc9eb02d7326a17812533fb`), verified 14/14 against live `sandbox-for-codex.wikidot.com` via authenticated AMC `list/ListPagesModule` (`%%content%%`) with `saved_source_matches=True` on Account B (`w96-s2-01`..`w96-s2-14`).

## Fixes

- **Issue #559 (`Deflist.php`)**: `Text_Wiki_Parse_Size::process()` hoists leading and trailing horizontal whitespace outside `Size` start/end tokens at parse time, recording `edge_lead` and `edge_trail` on those tokens. When a definition-list line contains `[[size ...]] : [[/size]]` (or nested `[[size]]`/`[[span]]` wrappers around `" : "`), that hoisting hid the literal `" : "` separator from `Deflist`. `Text_Wiki_Parse_Deflist::process()` now iteratively restores hoisted `edge_lead`/`edge_trail` spaces adjacent to `:` back inside both unscored `Span` and `Size` tokens (including nested combinations) before matching `/^(: )(.*)?( : )(.*)?$/Ums`.
- **Issue #560 (`Collapsible.php`)**: REFCORR221 (#540) deferred adjacent consecutive `Size:start` tokens immediately before `[[collapsible]]` to Stage 2 `libtidy.so.58`, but when a newline (or text) separated an outer `[[size]]` from an inner `[[size]]` preceding `[[collapsible]]`, `$matches[1]` only saw the inner `Size:start` token and still transferred the inner size onto the collapsible fold labels. `Text_Wiki_Parse_Collapsible::parse()` now records `Size` nesting depth across `$this->wiki->source` via `PREG_OFFSET_CAPTURE` and only assigns `$sid` when `count($leadSizeIds) === 1` and `_outerSizeDepthBefore($this->currentMatchOffset) === 0`, deferring all nested `[[size]]` wrappers around `[[collapsible]]` to Stage 2 `libtidy.so.58` while preserving single-`[[size]]` label transfer.

## Verification

- 14/14 cases in `conformance/refcorr224/cases.jsonl` (4 witnesses, 7 variations, 3 controls) live-verified on `sandbox-for-codex.wikidot.com` (`saved_source_matches=True`, 100% live-vs-local match).
- All 11 corrections/variations moved from `before-render.jsonl` to `after-render.jsonl`; all 3 controls remained unchanged.
