# REFCORR345 — Image `link=` leading form feed uses native PHP `trim()` semantics

Live-captured correction case `refcorr345-01` is pinned to the supplied live capture in `/tmp/oc_freeze2_rc345_capture.json` (slug `oc-ood-20261214-09`, `https://sandbox-for-codex.wikidot.com`): source `[[a_ href="#top"]]top[[/a]]\n[[image p.png link="\x0c/dest"]]\nnext` renders live as `<a href="#top">top</a><a href="//dest"><img src="/local--files//p.png" alt="p.png" class="image" /></a><br />\nnext`. Other cases are harness-derived non-regression controls/variations with no live claim.

## Issue Fixed

1. **Live correction (`refcorr345-01`)**: `Image::process()` stripped the discarded-C0 class (including `\x0c` form feed) from the `link` value before rendering, so `link="\x0c/dest"` became `/dest` and rendered `href="/dest"`. Live Wikidot uses PHP's native `trim()` charset (`" \n\r\t\v\0"`), which trims `\x0b` (VT) but not `\x0c`: the token keeps `\x0c/dest`, the renderer prepends `/` giving `/\x0c/dest`, and Stage-2 `libtidy` strips the `\x0c`, yielding `href="//dest"`. The fix applies only to the `link` key in the existing technical-attribute normalization loop: strip discarded C0 except `\x0c`, then `rtrim()` with the native charset. Width/class/style/height keep the previous `stripDiscardedC0` + `\f`-inclusive `trim()` unchanged, and the normalization stays after the leading CR/LF rejection and the anchored external-scheme guard.

## Boundaries Preserved (controls)

- `refcorr345-02`: `link="\x0b/dest"` (VT) is trimmed as before, rendering `href="/dest"` (harness-derived variation).
- `refcorr345-03`: leading VT `link="\x0bx"` still renders `href="/x"` (REFCORR339 boundary).
- `refcorr345-04`: leading FF `link="\fx"` still renders `href="/x"` (the prepended `/` plus Stage-2 `\x0c` stripping collapses to `/x`; REFCORR102 pin).
- `refcorr345-05`: plain `link="/dest"` still renders `href="/dest"`.
- `refcorr345-06`: plain relative `link="dest"` still renders `href="/dest"`.
- `refcorr345-07`: leading-space `link=" x"` still renders `href="/%20x"` (REFCORR87/102 boundary).
- `refcorr345-08`: `link="\x0b\x0c/dest"` renders `href="//dest"` (VT trimmed, FF preserved through the slash prepend; harness-derived variation).
- `refcorr345-09`: interior FF `link="a\x0cb"` still renders `href="/ab"` after Stage-2 stripping.
- `refcorr345-10`: leading CR `link="\rx"` still rejects the opener and stays literal (REFCORR102 boundary).

## Verification

- **Before fix**: `refcorr345-01` rendered `href="/dest"`; **after fix**: `10/10 PASS, 0/10 FAIL` in `verify_refcorr345.py`, matching the supplied live HTML byte-exactly (after the verifier's normalization).
- Full validation: `php -l` on `Image.php`, `python3 scripts/run_conformance.py --jobs 4`, and `python3 -m unittest scripts/test_fleet_tools.py` (see commit message for counts).


Note: Synthetic unmeasured case(s) refcorr345-02 reconciled/superseded by live-verified REFCORR346.
