# CORRECTION-REFCORR76 — heading-line collapsible ownership before a list follower (amended)

This file is the amended REFCORR76 record. The original round corrected
finding **1008** at snapshot-98 from element/text evidence whose raw HTML was
unobservable. A later frozen raw served-HTML capture refuted the ownership
inference, so the list-follower exception added by REFCORR76 is reverted in
the REFCORR83 follow-up round. No live access was used for this amendment.

## Original evidence boundary and caveat

The measured source remains byte-exact:

```wikidot
+ [[collapsible]]x[[/collapsible]]
* i
```

SHA-256 `2ac3eed78e0778c2422fdcb6f14266d3ca6907e487ffa016541fc07156ea4e57`.

The original frozen grouped probe page `muse-probe-t31-c` showed the same
collapsible heading/link `+ show block`, visible content `x`, and a following
list item `i`. That evidence was explicitly element/text inspection, not raw
outerHTML. Its caveat was:

> whether the following li contains a span wrapper is unobserved and is not pinned here

The original verifier therefore normalized `<li><span>i</span></li>` to
`<li>i</li>` and pinned only the inferred ownership question. That caveat was
written for exactly the eventuality that raw served HTML later became
available.

## Retiring raw capture

The follow-up evidence is the frozen staged pass recorded in
`/home/roku/.local/state/wikijump/muse-bhl/wj-completeness-review/PROBE-ELEM.md`
(SHA-256 `5d54513a4225c5105a283fc6a75bc889b09ed88204dd288aedf71295e65d1060`),
`probe-elem-captures.json` (SHA-256
`32c5f6c23e68acb3c5efb92df530707ecdcfe14eda1ef9c42fd24dfc9cb0e44c`), and the
byte-exact raw served page
`probe-elem-dom/muse-probeelem-d.html`, 29,650 bytes, SHA-256
`ae634a3ecd8b54833007e78a8fd8ac986275fb1139156efd8ae79700ccef8eee`. Its source
sidecar is SHA-256 `60fbe90824b55c228f98fccb1bbdc3e1d13be19e5a3bdb7a1758e74976dd7a32`.
The capture method is raw served HTML fetched anonymously over HTTP on
2026-12-04, saved byte-exact with a sha256 sidecar.

PROBE-ELEM.md's finding-1008 reading is quoted here:

> the list renders <ul><li>i</li></ul> with the item content bare; the collapsible body x renders after the block as <p><span>x</span></p>. The folded and unfolded link headings match the reference's markup.

The exact target fragment in that capture is SHA-256
`daed9ab939405af54f7a1cc14426683216d95f3523f01913d46beeedfc83fdea`:

```html
<h1 id="toc0"></h1>
<div class="collapsible-block">
<div class="collapsible-block-folded">
<h1 id="toc0"><a class="collapsible-block-link" href="javascript:;">+&nbsp;show&nbsp;block</a></h1>
<div class="collapsible-block-unfolded" style="display:none">
<div class="collapsible-block-unfolded-link">
<h1 id="toc0"><a class="collapsible-block-link" href="javascript:;">–&nbsp;hide&nbsp;block</a></h1>
<div class="collapsible-block-content">
<h1 id="toc0"></h1>
</div>
</div>
</div>
</div>
</div>
<p><span>x</span></p>
<ul>
<li>i</li>
</ul>
```

That fragment is byte-identical to the reference render recorded at
snapshot-95 before REFCORR76 (the same SHA-256,
`daed9ab939405af54f7a1cc14426683216d95f3523f01913d46beeedfc83fdea`). The
original element/text reading was therefore ownership-ambiguous: `x` belonged
outside the collapsible all along, while REFCORR76's inference that the list
follower moved it inside was wrong.

## Amended settlement and mechanism

The caveat is retired. Both formerly open questions are now exact pins:

- the follower list item is bare: `<li>i</li>`;
- the same-line body `x` is outside the collapsible as `<p><span>x</span></p>`;
- the collapsible content contains only the repeated empty heading shell.

The two divergences introduced at snapshot-98 share one seam. REFCORR76 moved
the Heading end placeholder inside the collapsible content and marked it
`collapsible_crossing` only when a root list follower matched. That changed
the invalid heading/collapsible crossing presented to the purifier: `x` was
redistributed into the repeated content heading, and the follower item acquired
a `<span>` in the repaired output. Reverting that exception restores the
original crossing shape. The ordinary Paragraph ownership of the outside body
and the established purify repair then produce exactly the frozen live bytes,
including the bare list item. There is no separate scoped body-placement
remainder.

The established multiline heading control is not reverted: its REFCORR47-era
crossing behavior still places `line1` inside the repeated content heading and
`line2` outside as a paragraph. The plain-text-follower control is likewise
unchanged. The ordered-list variation is a local movement variation only; the
frozen capture measures the unordered shape.

## Pins

`cases.jsonl` retains the three original byte-exact sources:

- `1008-heading-collapsible-list-follower` — the frozen finding source;
- `control-plain-follower` — an immediate plain-text follower specificity
  control;
- `control-multiline-heading` — the multiline heading composition regression
  control.

`expected.json` now pins exact corrected reference bytes with no `<li><span>`
normalization. `captures.json` preserves the original evidence provenance,
quotes the original caveat, marks it retired, and carries the follow-up raw
capture paths, SHA-256 values, exact fragment, and settlement.
`verify_refcorr76.py` checks exact renders, frozen source and capture hashes,
the exact live fragment, the bare list item, outside-body paragraph ownership,
absence of a target `collapsible_crossing` mark, and preservation of the
multiline control's established crossing.

Focused amended verifier output:

```text
REFCORR76 amended pins: finding 1008 exact raw-live settlement + 2 controls
  exact render pins:                3/3 failures=[]
  frozen evidence/source SHA:       pass failures=[]
  live-observed byte fidelity:      pass failures=[]
  heading-end ownership mechanism:  pass failures=[]
  li span caveat:                   retired; the exact bare-li bytes are pinned and no normalizer remains
```

The implementation movement, before/after replay pins, corpus audit, and full
validation for the revert are recorded in `conformance/refcorr83/`; this
file is the amended ownership record for the original REFCORR76 round.
