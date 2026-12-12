# REFCORR239

Date: 2026-12-13

Issue: #628 (`Tableadv`)

Summary: When an invalid or unclosed outer `[[table]]` precedes a valid inner `[[table]][[row]][[cell]]...[[/cell]][[/row]][[/table]]`, `Text_Wiki_Parse_Tableadv::process()` now falls back via `rejectOuterOrFallback()` instead of swallowing the entire outer span verbatim. First, when the outer body contains a non-glued inner `[[/table]]` at a line boundary, it retries flat non-recursive pairing from the outer opener to that inner closer (handling outer-prefix cell/row pairing, inter-row foster-parented `[[table]]`, and attributed-head backtracking). Otherwise, it leaves the outer opener literal and scans the remainder so valid inner tables (including multiple or deeply nested inner tables) still parse, while preserving glued `[[/table]][[/table]]` (REFCORR85/118) and nested-collapsible (REFCORR205) controls.

Cases: 12 live-verified Account C captures (`w102-rc239-01`..`w102-rc239-12`, all `saved_source_matches=True`): 4 corrections (`rc239-01`..`rc239-04`), 6 variations (`rc239-05`..`rc239-10`), and 2 controls (`rc239-11`, `rc239-12`).
