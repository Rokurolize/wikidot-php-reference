# REFCORR341 — Invisible-only Div with a Size+Span paragraph is not vanished

Live-captured correction case `refcorr341-01` is pinned to the supplied live capture in `/tmp/oc_freeze_rc341_capture.json` (slug `oc-freeze-adv1-06`, `https://sandbox-for-codex.wikidot.com`): source `[[div]]\n[[size 120%]][[/size]] [[span]][[/span]]\n[[/div]]\n\n[[size 90%]][[/size]]  after` renders live as `<div>\n<p></p>\n</div>\n<p>after</p>`. Other cases are harness-derived non-regression controls/variations with no live claim.

## Issue Fixed

1. **Live correction (`refcorr341-01`)**: `Tighten::suppressInvisibleOnlyContainers()` vanished an attributeless Div whose interior was a Paragraph wrapping invisible Size/Span empty atoms, removing the paragraph shell and producing only `<p>after</p>`. The suppression is now generalized with a narrow exception: when an otherwise invisible-only attributeless Div interior contains a Paragraph holding both a Size empty atom and a Span empty atom — the space-separated two-empty-element shape from the capture, whose authored space is consumed by Tighten's edge-space trim through the invisible atoms — the Div is not vanished. That paragraph start id is registered in the renderer's existing empty-paragraph sentinel map (`preserveEmptyRawPairParagraphs`, the REFCORR126 shield), so Stage 2 libtidy keeps the resulting `<div><p></p></div>` (the shape tidy preserves for two empty span elements with a space between them, while pruning a bare `<div></div>` and single-atom paragraphs) and the sentinel is stripped afterwards, leaving `<p></p>`. A blanket "any Paragraph token" exemption was rejected by evidence: it broke REFCORR84's mechanism pins (970 must still vanish in Tighten) and the raw-pair unattributed-div byte pin, and FFI tidy alone prunes `<div><p></p></div>` when the paragraph carries no span elements or sentinel.

## Boundaries Preserved (controls)

- `refcorr341-02` (variation): the same Size+Span paragraph standalone in a Div keeps `<div>\n<p></p>\n</div>`.
- `refcorr341-03` (variation): the same shape between paragraphs keeps the div shell between `<p>before</p>` and `<p>after</p>`.
- `refcorr341-04` (variation): nested attributeless Divs around the same paragraph both survive.
- `refcorr341-05`: a single Size empty atom in a Div still vanishes (REFCORR84 `variation-size-unattributed-div`).
- `refcorr341-06`: the REFCORR84 970-target empty-teletype Div still vanishes.
- `refcorr341-07`: a whitespace-only Span construct (two same-rule placeholders for one construct) still vanishes.
- `refcorr341-08`: the raw-pair `@@@@ @@@@` unattributed Div still vanishes (REFCORR84), while `refcorr341-09` keeps the attributed raw-pair shell `<div class="x">\n<p></p>\n</div>` (REFCORR126).
- `refcorr341-10`: the REFCORR84 nested-empty Div (968) still vanishes.
- `refcorr341-11`: a single Size atom in an attributed Div still renders `<div class="x"></div>` (REFCORR88).
- `refcorr341-12`: a text-bearing Div is unchanged.

## Verification

- **Before fix**: `refcorr341-01` rendered `<p>after</p>`; **after fix**: `12/12 PASS, 0/12 FAIL` in `verify_refcorr341.py`, matching the supplied live HTML for `refcorr341-01` byte-exactly (after the verifier's normalization).
- Full validation: `php -l` on the modified PHP file, `python3 scripts/run_conformance.py --jobs 4`, and `python3 -m unittest scripts/test_fleet_tools.py` (see commit message for counts). No live HTTP was used by this lane.
