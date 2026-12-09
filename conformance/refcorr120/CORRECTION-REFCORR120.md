# REFCORR120: REFCORR98 Tabview space is not in its own live capture

Classification: `correction` (live-backed by the frozen REFCORR98 saved-page
capture). Offline round: zero live HTTP requests were made.

## Symptom

For `[[tabview class="x"]]` the reference emitted
`class=&quot;x&quot; class=&quot;x&quot; \n<script …>` (trailing space before the
newline) in Stage-2 render. Live serves
`class=&quot;x&quot; class=&quot;x&quot;\n<script …>` with no space.

## Mechanism

REFCORR98 (p08-view-class) appended `$prefix .= ' '` after echoing the
opener attributes twice, claiming libtidy would emit a trailing space
matching live. Its own saved capture (`conformance/refcorr98/captures.json`,
case `w9-68-tabview-p08-view-class`, and
`conformance/contain/tabview/probe-captures.json`) shows no space. The
pre-REFCORR98 file already echoed the attributes twice with no space, so
the appended space was REFCORR98's only Tabview delta — and it was wrong.
The equivalence bank's intertag-whitespace normalizer masked the byte in
4 tabview cases (found by L1d lane `sub-282-norm` single-rule ablation).

## Fix

Remove the appended space in `text-wiki/Text/Wiki/Parse/Default/Tabview.php`
(one line plus comment). REFCORR98's historical pins stay untouched as
provenance; `verify_refcorr98.py` gains a REFCORR120 addendum in its
existing reconcile helper (space stripped from historical pins, mechanism
pin now asserts the no-space Stage-1 form, and the correction-movement
check expects baseline == current for w9-68 since the space was the whole
REFCORR98 delta).

## Evidence

- `before-render.jsonl` / `after-render.jsonl`: only the p08 case changes;
  both controls are byte-identical.
- After-render prefix equals the live capture prefix byte-for-byte:
  `class=&quot;x&quot; class=&quot;x&quot;\n<script type="text/javascript" src="/common--javascript/yahooui/tabview-min.js">`
  (script src host/slug differences vs the capture are the bank's known
  context salts, reconciled in `verify_refcorr98.py`).
- `conformance/refcorr98/verify_refcorr98.py` passes 6/6 sections with the
  fix (red on the before file: mechanism pin + expected pins fail).
