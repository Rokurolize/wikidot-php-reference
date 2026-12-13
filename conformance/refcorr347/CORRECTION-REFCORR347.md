# REFCORR347 — Oracle-Freeze Phase 4 OOD Confirmation Batch

6 brand-new unseen cross-cutting OOD probes (`gem-ood4-01`..`gem-ood4-06`) captured against live Wikidot (`https://sandbox-for-codex.wikidot.com`, Account A, single-threaded `>=15.5s` pacing, authenticated `#page-content` + `ViewSourceModule` `saved_source_matches: true`).

## Findings & Root-Cause Fixes
- **3/6 MATCH** (controls): `refcorr347-02`, `refcorr347-03`, `refcorr347-06`.
- **3/6 DIVERGENCES FIXED** at their true Wikidot design-intent root causes in `ExplicitListParser.php`:
  1. `refcorr347-01` (`ExplicitListParser::finalizeExplicitListBoundaries()`): An unscored explicit list (`[[ol]]...[[/ol]]`) with no internal blank-line separator that is immediately followed by `[[div]]` (which `Div.php` replaces with a synthetic `Newline` + `Div(start)` boundary, with no blank line before `[[div]]`) keeps its preceding lead line (`[[/ul]]<br />`) bare without `<p>` wrapping even when the lead is on line 1.
  2. `refcorr347-04` & `refcorr347-05` (`ExplicitListParser::parse()`): `neutralizeBlockBoundaryDeflistSeparator()` was neutralizing `: a : b` after `> q` inside block-initial unwrapped scored lists (`[[div]]`/`[[ul_]]` and `[[ul]][[li]][[ol_]]`), suppressing `<dl>` and (in `refcorr347-05`) preventing `Deflist.php` from consuming the trailing `explist_eof` `Newline` token. Restricting `neutralizeBlockBoundaryDeflistSeparator()` to inline-initial unwrapped scored lists (`!$this->explicitSegmentStartsWithBlock($chunk)`) fixes both `<dl>` formation and `refcorr347-05`'s trailing `<br />` while preserving `refcorr342-01` (`[[ul_]]
[[li]] one...`).
