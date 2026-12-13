# REFCORR344 — Oracle-Freeze Phase 3 OOD Confirmation Batch

8 brand-new unseen cross-cutting OOD probes (`gem-ood3-01`..`gem-ood3-08`) captured against live Wikidot (`https://sandbox-for-codex.wikidot.com`, Account A, single-threaded `>=15.5s` pacing, authenticated `#page-content` + `ViewSourceModule` `saved_source_matches: true`).

## Initial Live vs PHP Results (on `dfb0466`)
- **4/8 MATCH** (controls): `refcorr344-01`, `refcorr344-02`, `refcorr344-05`, `refcorr344-08`.
- **4/8 DIVERGENCES** (fixed cleanly at root cause):
  1. `refcorr344-03` (`Div.php`): An earlier unmatched `[[/ol]]` canceled out a later balanced `[[ul]]` in the global open/close count check for `$matches[5]`, suppressing `<br />` before the following `[[div]]`. Replaced the global count with a proper tag-matched `ul`/`ol` stack walk over `$beforeClose`.
  2. `refcorr344-04` (`TokenTraits.php`): Empty angle-bracket raw (`@<>@`) renders an inline `<span style="white-space: pre-wrap;"></span>`, so two space-separated empty inline elements involving `@<>@` inside an attributeless `[[div]]` preserve `<div><p></p></div>` through Stage 2 libtidy just like `[[span]][[/span]]`. Generalized `TokenTraits::isStandaloneEmptyInlineElement()` to include empty angle-`Raw` tokens.
  3. `refcorr344-06` (`WikidotInlineEdgeHelper.php`, `Span.php`, `Size.php`, `TokenTraits.php`): `WikidotInlineEdgeHelper::emptyAtom()` emits a 2-token `ws_pair` for a single whitespace-only `[[span]] [[/span]]`. Marking the two halves `'start'`/`'end'` directly in `emptyAtom()` (removing duplicate loops in `Span.php` and `Size.php`) lets `TokenTraits::isStandaloneEmptyInlineElement()` count a `ws_pair` once (still pruning a single `[[span]] [[/span]]`) while preserving `<div><p></p></div>` when paired with another empty inline element (`[[span]] [[/span]] [[size 120%]][[/size]]`).
  4. `refcorr344-07` (`ExplicitListParser.php`): `neutralizeBlockBoundaryDeflistSeparator()` was applied to all explicit lists without `!empty($opener['scored'])`, wrongly neutralizing `: a : b` after `> q` inside unscored `[[div]]
[[ul]]`. Gated it on `!empty($opener['scored']) && !$opener['in_li']`, matching live Wikidot and `REFCORR342`.
