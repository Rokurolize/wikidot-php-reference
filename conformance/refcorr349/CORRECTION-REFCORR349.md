# REFCORR349 — Oracle-Freeze Phase 6 OOD Confirmation Batch

5 brand-new unseen cross-cutting OOD probes (`gem-ood6-01`..`gem-ood6-05`) captured against live Wikidot (`https://sandbox-for-codex.wikidot.com`, Account A, single-threaded `>=16.0s` pacing, authenticated `#page-content` + `ViewSourceModule` `saved_source_matches: true`).

## Initial Live vs PHP Results (on `8e31e90`)
- **4/5 MATCH** (controls): `refcorr349-01`, `refcorr349-02`, `refcorr349-03`, `refcorr349-05`.
- **1/5 DIVERGENCE** (fixed cleanly at root cause):
  - `refcorr349-04` (`TableadvHelper.php`): `TableadvHelper::applyOuterBoundary()` already skipped appending a trailing `\n` when `$replacement` ends with a literal demoted `[[/table]]`, but omitted the symmetric leading guard when `$replacement` starts with a literal demoted `[[table` opener (`[[table]][[table class="z"]]...`). Adding `strncasecmp($replacement, '[[table', 7) !== 0` prevents prepending a spurious `\n` before literal `[[table]]` after `[[/div]]\n`, restoring `<br />\n[[table]]\n<table class="z">` instead of `<p>[[table]]</p>`.
