# CORRECTION-REFCORR75: @@ empty-owner interaction in strike and link grammar

REFCORR75 corrects one shared Raw-rule ownership defect behind findings 1111 and 1104.

## Frozen evidence and caveats

The evidence is the immutable 2026-11-29 grouped probe record `/home/roku/.local/state/wikijump/muse-bhl/lanes/probe-t5-adjudicate/probe-captures-20261129.json` plus its routing record. No new live probe cycle was spent.

- 1111, source `@@@@--@@\n @@@@--@@`: live forms strikethrough, with two visible `@@` lines in one paragraph separated by a line break. The per-source attribution of the 1109/1111 pair was inferred from line spacing on the grouped probe page, not labelled. This record therefore pins the shape carried by the brief — strike formed, two visible `@@` lines inside one strike span, one paragraph — but does not pin any inferred byte pairing with the neighboring 1109 probe. The browser capture is element/style inspection, not raw `outerHTML`.
- 1104, source `[http://x/ @@@@x@@]`: live does not form the `[url text]` link. The bare URL becomes the only anchor (`href` and text `http://x/`), and the visible text is `[http://x/ x@@]` with literal brackets. The browser prose misnumbered adjacent page-B ids, but the frozen record maps the row by content; the unrelated 1114 leading-space defect does not affect this line.

At snapshot-95 the reference instead rendered 1111 as em dashes with no strike and formed the labeled link `x@@` for 1104.

## Mechanism

The two shapes share one mechanism. In the Raw scanner, when a 4-or-more-@ opener run is followed by a two- or three-byte closing run, the first four opener bytes are already an empty-Raw construct. The scanner emitted the canceled body and literal trailing @ bytes but omitted that empty Raw token. The missing token was observable downstream even though the token itself renders as nothing:

- in 1111 each line's empty owner stands before the trailing `--@@` residue. The second owner makes the strike body's end non-whitespace, so Strikethrough can pair across the soft line break before Typography claims the dashes. Because the closing `--` belongs to that canceled empty-Raw construct, the trailing `@` residue is consumed inside the strike before the end token rather than after it;
- in 1104 the empty owner inside the bracket label makes the label ineligible for the described-URL grammar, so the described form is refused and the ordinary bare-URL rule claims only `http://x/`, leaving the brackets and trailing `x@@` visible.

The correction allocates the already-owned empty Raw token in that branch and teaches Strikethrough to keep the contiguous trailing `@` residue inside a close owned by such an empty Raw token. It does not change Url, Typography, Tighten, or any renderer.

## Pins and validation

`cases.jsonl` contains the two findings and five controls: an ordinary described link, the established `@@@@x@@@@` invisible-cancellation shape, the settled 1096 Raw×strike control, an ordinary strike whose trailing `@@` is not empty-Raw-owned, and a bare empty-Raw owner whose trailing `@@` remains outside the strike because that owner did not come from the canceled `--@@` construct. `expected.json` byte-pins the corrected reference outputs; `captures.json` records the frozen element-inspection evidence and its caveats; `verify_refcorr75.py` checks exact renders, source hashes, the live-observed shapes, and the shared empty-owner token mechanism. The verifier intentionally does not fabricate raw live HTML, target attributes, or the inferred 1109/1111 byte pairing that the browser capture did not expose.

Final validation output and the corpus/gate sweep are recorded in the lane's `RESULT.md`.
