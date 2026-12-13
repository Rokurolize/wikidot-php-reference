# REFCORR257: Url described-link inline-math yield when `[[$...$]]` appears in URL href (#698)

## Summary

REFCORR257 resolves live-verified `Text_Wiki_Parse_Url::processDescr()` parity divergence `#698` discovered by Wave 113 White-Box Conformance Fuzzer #109 (`w113-f109-03`) against `https://sandbox-for-codex.wikidot.com`. All 18 cases (`rc257-01`..`rc257-18`, slugs `w113-rc257-01`..`w113-rc257-18`) were live-captured on Account C via authenticated AMC `list/ListPagesModule` (`separate="yes"`, `%%content%%`) with `saved_source_matches=True` on 18/18.

## Root Cause and Fix

In `text-wiki/Text/Wiki/Parse/Default/Url.php` (`Text_Wiki_Parse_Url::processDescr()`), the C5 inline-math yield guard previously checked only `$matches[3]` (the link label) for `[[$`, and the REFCORR253 (`#681`) math-closer guard only checked `$linePrefix` before `$matchOffset` for an unclosed `[[$`. When a described URL's href (`$matches[2]`) contained an inline-math opener `[[$` closed by `$]]` later on the same line (inside the href, across the label, or after the match), `processDescr()` claimed the entire bracket span as a single described `<a>` instead of yielding so bare-URL C4 stops at `[[$` and `Mathinline` claims `[[$...$]]`.

`processDescr()` now checks `$matches[2]` for `[[$` and yields when a matching `$]]` appears later on the same line (while keeping unclosed `[[$` in the href without a same-line `$]]` claimed as a described URL, matching `rc257-04`).

## Case Classification

- **1 correction**: `rc257-01` (`#698` witness `[http://example.com/[[$x$]] label]`).
- **11 variations**: `rc257-02` (`*` new-window prefix), `rc257-03` (mid-path `[[$x$]]`), `rc257-05` (`[[$` in href closed by `$]]` in label), `rc257-06` (two `[[$...$]]` spans in href), `rc257-08` (`https://`), `rc257-09` (`ftp://`), `rc257-10` (relative `/path`), `rc257-11` (`*` relative `/path`), `rc257-12` (surrounding prose), `rc257-13` (double outer brackets), `rc257-14` (followed by normal described link).
- **6 controls**: `rc257-04` (unclosed `[[$` in href without `$]]` stays claimed), `rc257-07` (inline math in both href and label), `rc257-15` (bare URLs with `[[$...$]]`), `rc257-16` (`[[b]]` without `$`), `rc257-17` (`$]]` without `[[$`), `rc257-18` (`#681` control `[http://example.com/a]]b foo$]`).

## Replay Addendum (REFCORR258 Ordering)

Because REFCORR258 (`#704`, PR `#708`) was merged onto `main` before REFCORR257 (`#700`) and moved `Mathinline` ahead of `Url`/`Email` in `text-wiki/Text/Wiki.php`, replaying `Url.php.before-refcorr257` alone against current `main` already produces the fixed output. `verify_refcorr257.py` therefore overlays both `Url.php.before-refcorr257` and `../refcorr258/Wiki.php.before-refcorr258` when replaying `before-render.jsonl`, while keeping all 18 current-tree / after-render assertions strictly enforced.
