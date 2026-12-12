# REFCORR242

Date: 2026-12-13

Issue: #641 (`Size` / `Collapsible`)

Summary: When an outer `[[size ...]]...[[/size]]` wraps a `[[collapsible]]...[[/collapsible]]` whose single-line body contains a nested `[[size]]` or `[[span]]` while the outer `[[size]]` stays open past `[[/collapsible]]`, `Text_Wiki_Parse_Collapsible::process()` previously rescoped the body and unconditionally re-opened `$outerStart` (`<span style="font-size:...">`) after `[[/collapsible]]` (and on `hideLocation="both"` bottom hide links). On live Wikidot, Stage 2 libtidy terminates outer-span propagation at the inner `</span>` closer inside `.collapsible-block-content`, leaving bottom hide links and trailing content unwrapped. Skipping manual body rescoping when `$endPos === null && $hasNestedSpanOrSize` leaves the original outer `Size:start` intact so Stage 2 libtidy reproduces live Wikidot natively.

Cases: 12 live-verified Account C captures (`w103-rc242-01`..`w103-rc242-12`, all `saved_source_matches=True`): 2 corrections (`rc242-01`..`rc242-02`), 7 variations (`rc242-03`, `rc242-04`, `rc242-06`..`rc242-10`), and 3 controls (`rc242-05`, `rc242-11`, `rc242-12`).
