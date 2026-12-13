# REFCORR339: Design-Intent Fixes for `Div.php` and `Image.php`

- **Date**: 2026-12-14
- **Live provenance**: Read-only authenticated AMC `list/ListPagesModule` (`separate="yes"`, `%%content%%`) + `viewsource/ViewSourceModule` on already-saved pages `oc-probe2b-20261214-08` (page_id `1470306611`) and `oc-probe2b-20261214-12` (page_id `1470306618`) on `https://sandbox-for-codex.wikidot.com` (Account A, zero new page saves, `saved_source_matches=True`).

## Root Causes and Fixes

1. **`Div.php` (`oc-probe2b-20261214-08`)**:
   - **Source**: `[[div]]\na [[div b[[/div]] c]]\n[[/div]]`
   - **Live HTML**: `<div>a` (unclosed `<div>`, verified in both `ListPagesModule` and `#page-content`).
   - **Root cause**: In `Div::_parseOnce()`, `$swallowsClose` only detected `[[/div]]` swallowed *after* a preceding `]]` (`/\]\].*\[\[\/div(?:\]\]|$)/is`). When an unclosed `[[div b` prefix had no `]]` before `[[/div]]`, its DOTALL attribute scan swallowed `[[/div]]` unchecked and prevented Pass 1 from pairing the outer `[[div]]` with the first `[[/div]]`.
   - **Design-intent fix**: Generalize `$swallowsClose` to `/\[\[\/div(?:\]\]|$)/i` so any `[[/div]]` (or trailing `[[/div`) swallowed inside a nested opener's DOTALL tail triggers the closer-count check matching PCRE `(?R)` backtracking. Pass 1 then pairs the outer `[[div]]` with the first `[[/div]]`, and Pass 2 matches `[[div b...c]]\n[[/div]]`, swallowing the outer `Div:end` token and vanishing as an empty attributeless div, reproducing `<div>a` byte-for-byte.

2. **`Image.php` (`oc-probe2b-20261214-12`)**:
   - **Source**: `[[image pic.png link="\x0bx"]]`
   - **Live HTML**: `<a href="/x"><img src="/local--files/oc-probe2b-20261214-12/pic.png" alt="pic.png" class="image" /></a>`
   - **Root cause**: `Image::process()` carried an unmeasured snapshot-109 guard (`strpos("\t\v\f\r\n", $options['attr']['link'][0]) !== false`) that rejected leading `\x0B` (VT) and `\x0C` (FF) on non-external `link=` values before `WikidotUri::stripDiscardedC0()` could strip discarded C0 bytes. (`\t` is already expanded to spaces by `Prefilter.php`.)
   - **Design-intent fix**: Restrict the non-external leading-character rejection guard to line breaks (`strpos("\r\n", ...)`) so leading discarded C0 whitespace (`\x0B` VT, `\x0C` FF) flows into `WikidotUri::stripDiscardedC0()` / PHP `trim()` normalization, rendering `<a href="/x">...</a>`. Reconciled the two unmeasured snapshot-109 pins (`2190-image-vt`, `2190-image-ff`) in `conformance/refcorr102/verify_refcorr102_port_refcorr87_54fa9c03.py`.
