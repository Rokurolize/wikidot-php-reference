# REFCORR413: attributes without a value on an embedded `<iframe>`

Live runs a somewhat older Tidy than libtidy 5.8. It does not know the boolean attributes `muted`, `open` and `playsinline`, so it prints them as `muted=""`, where 5.8 prints `muted="muted"`. The page `wpr-bh-arch3-a02`, saved on `sandbox-for-codex` on 2026-12-28, tries all 35 boolean attributes on one `<iframe>`, and those three are the only ones that differ. `captures.json` has the full provenance.

REFCORR109 and 123 had found `playsinline` and `open`. Their fix looked at the whole page: one `open="open"` anywhere kept 5.8's form for every `<iframe>`. The three names are now hidden from 5.8 while it runs, which gives live's output for each `<iframe>` by itself. Only attribute names are hidden, never the same words within a value; `refcorr413-names-in-values` is a control for that, without a capture.

The other workaround in `Stage2Purifier` was not a difference between versions. The gallery printed a line break between its two `<script>` elements, and Tidy made a space of it. Without that line break the output is live's. This changes the raw Stage 1 output of a gallery with a viewer.

The second save and the cache of small fragments changed nothing in 7,408 pages and did not save time, so they are removed.
