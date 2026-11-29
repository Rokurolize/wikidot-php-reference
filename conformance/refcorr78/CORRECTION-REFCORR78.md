# CORRECTION-REFCORR78 — trailing footnote lead-in must not wrap the fallback footer

## Status

REFCORR78 is an executable parser correction in
`text-wiki/Text/Wiki/Parse/Default/Paragraph.php`. It corrects finding 1160 for
source `[[footnote]][[/footnote]]\` (SHA-256
`64639d5bcedd6da792ebb1271581b57794302c8e4b60f2bab14c8c2664f02691`). No live
access was used: the evidence is the immutable grouped capture
`task31/triage-probes-2` on `muse-probe-t31-o` from the 2026-11-29 frozen probe
run.

## Frozen evidence and caveats

The grouped frozen capture records that the empty-footnote body reference is a
bare root-level sibling inside `#page-content`, not inside a `<p>` node, and
that the footnotes footer closes cleanly after the last entry with no stray
empty `<p>`. In that page context the reference number is 6; the number is
page-contextual and is not pinned. The same capture family records the literal
backslash control, the nonempty body `x` control, and the plain `a\` control.
The capture method exposed element type/href/text and `#page-content` text
nodes, not raw outerHTML, and the grouped row is a single browser readback
rather than a repeated-read stability capture; therefore exact onclick
attributes are unobserved and the presence or absence of a `<br>` immediately
before the footer is also not live-pinned. The verifier pins structure, not those unobserved details.

## Reference divergence re-derived locally

At snapshot-95 the reference rendered the exact primary source as a paragraph
whose run crossed into the automatically appended footnote footer:

```html
<p><sup class="footnoteref">…</sup><br />
<div class="footnotes-footer">…<div class="footnote-footer" id="footnote-1">…</p>

</div></div>
```

That output has two coupled structural defects: the body reference is inside a
`<p>`, and that paragraph crosses the footer boundary so a stray `</p>` is
inside the footer item. A literal-text lead such as `a` before the same trailing
footnote already escaped the wrapper because `runIsBlockLead()` recognized the
literal lead; the token-only footnote lead did not.

## Mechanism

The trailing backslash is not literal output in the primary source. Concatlines
treats backslash-newline as a line continuation. In the end-of-source case this
removes the newline that would otherwise become a blank-line paragraph break,
leaving one newline between the footnote token and the fallback footer insertion.
The Footnoteblock rule appends the fallback footer at end-of-source; Newline then
converts the single remaining newline to a break atom. Paragraph's run wrapper
subsequently starts before the Footnote token and ends after footer tokens.

`runIsBlockLead()` already suppresses that wrapper when literal inline text
leads into a block boundary, but a Footnote token is neither literal text nor
one of Paragraph's skipped block rules. A run containing only footnote
references before the footer therefore looked like a wrappable token-only run.
The correction treats a Footnote token before the first block token as visible
inline lead content **only when that first block is `footnoteblock`**. Other
block lead-ins keep the established literal-text rule. The result is that the
footnote reference and break remain root-level content and the fallback footer
is never nested inside the paragraph.

## Negative controls

The correction deliberately preserves two settled distinctions:

- `[[footnote]][[/footnote]]` without the trailing continuation still renders
  as `<p><sup class="footnoteref">…</sup></p>` followed by a clean footer. The
  shared footnote-alone live probe pinned that wrapper in REFCORR73.
- `[[footnote]][[/footnote]]\ ` keeps the backslash literal inside the
  paragraph because the trailing space prevents line continuation.

The nonempty-body and two-reference cases pin that the correction is not limited
to one empty footnote: footer bodies remain in the footer, and adjacent token-
only footnote leads remain bare when they run into the fallback footer.

## Named remainder

The grouped page also places several earlier footnote references on a centred
line created by `= [[span]][[/span]]`. The frozen inspection simultaneously
reports bare parentage for those references and centred rendering for the line.
Those two properties cannot be represented consistently by forcing the refs out
of the centred paragraph. The coordinator explicitly decided the scope: do not
force that empty-centred footnote-only parentage; correct only the fallback-
footnoteblock lead-in. The centred empty-span parentage therefore remains a
named open remainder, outside REFCORR78.

## Files and pins

- `Paragraph.php.before-refcorr78` is the byte-exact snapshot-95 copy of the
  edited parser file; its SHA-256 is
  `db872cf56dd844d7e2f5361fe61aa283994717bc0d35876c4cdc31bf58258ffe`, verified
  against `git show snapshot-95:...` by the pin verifier.
- `cases.jsonl` contains the primary exact source, nonempty/two-reference
  variants, the literal-text lead control, and the two negative controls.
- `captures.json` embeds the frozen grouped-page evidence and provenance caveats,
  including the reconstructed byte-exact `muse-probe-t31-o` page source SHA-256
  `8a7712aa5464cd97ffb38eb64945e22334cab490d421ab56d6be31d7e63b6103`.
- `expected.json` contains normalized reference-render pins. Normalization masks
  page-contextual footnote numbers while preserving their relative sequence,
  removes unobserved onclick attributes, and removes only the immediate
  pre-footer `<br>` whose presence was unobserved.
- `verify_refcorr78.py` checks those normalized byte pins, capture/source hash
  validity, the before-copy chain, and a structural fragment oracle: bare
  footnote refs for the targeted cases, paragraph wrapping retained for the
  controls, the footer outside every paragraph, and no crossing or unmatched
  footer/paragraph tag boundary. The same structural oracle is checked again
  after exactly one purifyHtml/libtidy-equivalent pass over the reference
  output, matching the binding comparison discipline without claiming a raw
  live byte capture.

## Validation

Final pin-verifier output:

```text
REFCORR78 finding: 1160 fallback-footnoteblock lead-in structure
  normalized reference-render pins: 6/6 failures=[]
  structural oracle:                6/6 failures={}
  one-purify structural oracle:     6/6 failures={} tidy=[]
  frozen capture validity/SHA:      6/6 failures=[]
  before-copy chain:                sha256=True snapshot-95=True
  evidence caveat:                  no raw outerHTML; numbers/onclick/pre-footer-br are not live-pinned
  named remainder:                  empty-centred footnote-only parentage left open by coordinator decision
```

The full verifier sweep enumerated 50 verifier scripts from the tree and all 50
passed. The four frozen gates passed at `S_local_71` 71/71, `S_diag_44` 44/44,
`S_holdout_step4_150` 150/150, and `S_holdout_fresh_150` 150/150. The fixed-tree
full-corpus cache covers all 1,031 chunks and 102,858 EN/JP/CN/KO pages exactly,
with zero render errors. The byte-level baseline/fixed movement census compared
all 1,031 chunk pairs and found zero moved pages; direction adjudication
therefore has zero regressed, zero improved, zero unchanged, and zero unmeasured
movement rows. See the lane `RESULT.md` for audit file paths and provenance.
