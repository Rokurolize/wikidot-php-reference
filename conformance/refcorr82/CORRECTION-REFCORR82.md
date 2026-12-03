# CORRECTION-REFCORR82: nested empty div disappearance

REFCORR82 corrects the reference parser for finding 1117 from the frozen PROBE31O evidence: the exact three-line source `[[div]]` / `[[div]][[/div]]` / `[[/div]]` contributes no bytes on live. No live probe cycle or production read was spent for this correction.

## Frozen evidence

The evidence is the grouped full-`outerHTML` capture of `sigma10-jp-test/muse-probe31o-c` recorded in `/home/roku/.local/state/wikijump/muse-bhl/wj-completeness-review/PROBE31O.md` and `/home/roku/.local/state/wikijump/muse-bhl/wj-completeness-review/probe31o-captures.json`. The full page HTML SHA-256 is `a944b2e41149306ea53b6836a11a284b920be2ce6e4096e6dcc7f7f4948dcb27`. The saved page source places the exact target shape after the collapsible/`y` shape and before the three footnote shapes. The captured `#page-content` top-level children are exactly `h1#toc0`, `div.collapsible-block`, `p` containing `y`, and `div.footnotes-footer`; there is no bare div element and no paragraph containing literal `[[div]]` tokens. The live pin is therefore an absence claim: the construct contributes zero bytes in that mid-page context.

The evidence caveat is explicit: the frozen capture is grouped mid-page evidence, not a standalone probe page. This correction implements the construct-property story: the empty nested construct itself vanishes, subject to the established block-boundary effects of vanished empty-div tokens. A live counterexample in which the same isolated construct emits any element or literal bytes would refute that story. A context-only disappearance caused solely by neighboring collapsible or footnote markup would also refute it. The brief forbids new live access, so the standalone empty render is the mandated correction target rather than a separate live measurement.

## Mechanism

At snapshot-102 the Div scanner's first-closer discipline initially pairs the outer opener with the malformed inner shape's closer, because `[[div]][[/div]]` is not itself a valid same-line div opener. The replacement then puts the malformed opener on its own line and reparses it around the stranded outer end token. This compositional artifact produced four real Div token boundaries and rendered `<div><div></div></div>` for the standalone target.

`text-wiki/Text/Wiki/Parse/Default/Div.php` now recognizes that exact stranded-end composition while it is still in the Div parse. When the reparsed inner div is attributeless and unscored, its whole effective body is one stranded Div end placeholder, the matching start/end pair is an attributeless unscored outer pair, and the source span between that outer start token and the inner opener is whitespace only, both the inner pair and the stranded outer pair are marked with the existing `vanished` option. The renderer already emits nothing for vanished Div tokens, so the whole malformed nested-empty construct disappears without relying on tidy.

The guard is deliberately narrow. It does not suppress a text-bearing outer div (`[[div]]\nA[[div]][[/div]]\n[[/div]]`), a class-bearing outer div, a non-empty nested div, or the balanced nested-empty shape `[[div]]\n[[div]]\n[[/div]]\n[[/div]]` whose inner valid empty div already vanishes but whose outer div remains. The scanner now passes the current match's source-open offset internally as match slot 6 so the whitespace-only guard inspects the actual span rather than guessing from a whole-source search. Renderers and all other parse rules are unchanged. The pre-correction file is `Div.php.before-refcorr82` (SHA-256 `4b8a082eb64754da99fce8f487b17c2da3c8bf5d6dccad1b1d2433fd864859b1`).

## Pins

`conformance/refcorr82/` contains:

- `cases.jsonl`: the live-backed target, two local mechanism variations, and ten close non-regression controls;
- `captures.json`: the zero-byte absence pin, exact grouped-page provenance, page-source/page-content hashes, top-level-child evidence, and the explicit mid-page caveat;
- `expected.json`: exact corrected reference fragments after stripping only the harness driver's trailing newline padding;
- `before-render.jsonl` and `after-render.jsonl`: movement records for the target and mechanism variations;
- `Div.php.before-refcorr82`: byte-identical snapshot-102 predecessor;
- `verify_refcorr82.py`: exact source/render/capture pins, an independent standalone absence oracle, structural frozen-live absence checks, binding one-purify canonical comparison, a purify-pass sanity fixture, before-replay and movement scope checks, token-mechanism checks, and the snapshot-102 before-copy chain.

The control inventory covers the brief-required close controls: a one-line single empty div, empty divs with text siblings before and after in inline and line forms, direct and balanced non-empty nested divs, an empty class-bearing div, a class-bearing outer nested shape, a text-bearing outer nested shape, the balanced nested-empty shape, and the already-settled valid empty div. Controls are reference-behavior pins only; except for the grouped target evidence, no live agreement is claimed for them.

Final focused pin-verifier output before the full-tree sweep:

```text
REFCORR82 pins: 1 live-backed zero-byte correction + 2 mechanism variations + 10 nonregression controls
  source hash pins:              13/13 failures=[]
  expected-render byte pins:     13/13 failures=[]
  frozen capture validity/SHA:   pass failures=[]
  standalone absence oracle:     pass failures=[]
  frozen live absence oracle:    pass failures=[]
  one-purify canonical fidelity: 1/1 failures=[]
  canonicalization sanity:       pass failures=[]
  correction movement:           1/1 failures=[]
  mechanism variation movement:  2/2 failures=[]
  control byte identity:         10/10 failures=[]
  before-render replay pins:     3/3 failures=[]
  after-render record pins:      3/3 failures=[]
  token mechanism pins:          pass failures=[]
  before-copy chain:             sha256=True snapshot-102=True
  evidence caveat:               live absence is mid-page grouped evidence; standalone empty render is the mandated correction target, not a separate live probe
```

The binding comparison is preserved: frozen live bytes are canonicalized directly, while reference bytes are canonicalized after exactly one purifyHtml/libtidy-equivalent pass, never tidied twice. No masking or additional normalization is used. The canonicalization sanity check fails if the verifier's purify pass is removed.

## Full validation summary

After the focused pins passed, the full tree verifier sweep passed 57/57 verifier scripts with failures `[]`. The four frozen gates passed exactly: `S_local_71` 71/71, `S_diag_44` 44/44, `S_holdout_step4_150` 150/150, and `S_holdout_fresh_150` 150/150. The corrected full-corpus render covered all 102,858 EN/JP/CN/KO pages in 1,031 chunks with exact ID order and zero render errors. Byte-for-byte comparison against the snapshot-102 baseline cache found zero moved pages and zero different chunk pairs, so direction adjudication had zero improved, zero regressed, zero unchanged, and zero unmeasured moved cases. The landing bar is therefore met with zero verifier-confirmed regressions across EN/JP/CN/KO under the binding one-purify metric.

## Older empty-element family

This correction intentionally does not settle findings 968, 970, 974, 1041, or 1153. Its only bearing is negative and specific to 968: the balanced nested-empty shape `[[div]]\n[[div]]\n[[/div]]\n[[/div]]` remains byte-identical at `<div></div>` because the mechanism requires a stranded end placeholder produced by the malformed one-line inner shape. It does not propagate ordinary vanished-inner emptiness outward, so it neither pins nor corrects the older open family.

## REFCORR84 supersession addendum

The final paragraph above was correct when REFCORR82 landed: the malformed stranded-end mechanism did not itself propagate ordinary vanished-inner emptiness outward. PROBE-ELEM later positively settled finding 968: the balanced nested-empty shape is live-empty too. REFCORR84 therefore adds a final Tighten-stream propagation pass, and `control-valid-nested-empty` now renders zero bytes rather than `<div></div>`. That case is retained as a superseded neighbour in the REFCORR82 verifier, while the nine remaining controls still test the narrowness of the original stranded-end guard. This addendum does not weaken or alter the 1117 correction itself.
