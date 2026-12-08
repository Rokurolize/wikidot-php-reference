# CORRECTION-REFCORR84: invisible-only empty-element propagation

REFCORR84 corrects the reference parser for frozen findings 968, 970, and 1041 from the PROBE-ELEM staged pass. No live probe cycle, production read, sandbox write, or other live access was spent for this correction.

## Integration note

This round was originally prepared and corpus-audited against snapshot-104. It has been integrated onto snapshot-106 at merge commit `67fe49d305465c469c78bfe6bdc4661f41a124d8`. The anchorspace round retains `conformance/refcorr-next/`; this empty-element round uses `conformance/refcorr84/` and `verify_refcorr84.py`. The neighbouring REFCORR79 amendment keeps both later supersessions distinct: 1024 belongs to the anchorspace round, while 968/970/1041 belong to this round.

## Frozen evidence

The evidence is `/home/roku/.local/state/wikijump/muse-bhl/wj-completeness-review/PROBE-ELEM.md`, `probe-elem-captures.json`, and the byte-exact raw served HTML files under `probe-elem-dom/` in the same directory.

- Finding 968, page `muse-probeelem-a`: capture SHA-256 `a30cc5b67587a398220ff49cb1f53dd511772847d33d691125b28328cb36ea23`, 27,984 bytes. The saved page source is exactly `[[div]]\n[[div]]\n[[/div]]\n[[/div]]` (SHA-256 `4e9511a36fed739bfcd73bcab4ba8b2baa88c536736d9e69e49d6b9a36f5dee5`), and `#page-content` is whitespace only. This is exact standalone absence evidence: the construct contributes no element or literal bytes.
- Finding 970, page `muse-probeelem-c`: capture SHA-256 `2c5f9b29b0f9d6bf3c01079a52e5ace81c0615ba30765616c814ba1bb738b789`, 28,251 bytes. The target occurs once between `PROBEC-970-ABOVE` and `PROBEC-970-BELOW`, whose live paragraphs are adjacent with nothing between them. This is exact mid-page absence evidence. The standalone zero-byte render is the brief-mandated correction target, not a separate standalone live measurement.
- Finding 1041, same capture. The live context is exactly `<p>PROBEC-1041-ABOVE</p>\n<p>x</p>\n<p>PROBEC-1041-BELOW</p>`; the target fragment is `<p>x</p>` with no span element.

Both calibration controls in the frozen pass read as expected: the REFCORR82 stranded-end shape vanished and an ordinary non-empty div rendered. The absence readings are therefore trustworthy within their recorded scope.

## Mechanism

At snapshot-104 the three divergences were composition remnants rather than three independent scanner spellings:

- in 968, the inner valid empty div vanished during Div parsing, but only after the outer div had already been tokenized, so the outer empty pair remained visible as `<div></div>`;
- in 970, the empty teletype construct was erased by a later inline rule after the outer div had scanned, leaving an empty paragraph shell inside the div;
- in 1041, the inner span had already become a zero-output empty atom when the outer span scanned, leaving an outer empty span element after `x`.

`text-wiki/Text/Wiki/Parse/Default/Tighten.php` now performs a final parse-stream suppression pass after all ordinary rules have composed and before the source is handed back for rendering. It splits the residual source into text and token-placeholder segments and recursively tests whether a container body can contribute any rendered byte. Only already-settled invisible atoms are transparent: comments, empty Raw tokens, vanished Div tokens, Span/Size `empty` atoms, and Paragraph `divalign_shell` tokens. Empty paragraph pairs are transparent only while testing an enclosing container; they are not deleted at top level.

The containers eligible for suppression are deliberately narrow: attributeless, unscored Div pairs and attributeless Span pairs. Attributed or scored container pairs are never suppressed, and non-empty content, visible text, unfamiliar tokens, and non-empty nested structures all remain visible. This container boundary does not contradict the invisible-atom list: for example, an attributed whitespace-only span that the Span rule has already reduced to its zero-output `empty` atom is no longer a visible attributed pair, so it is transparent when testing an outer container. Pair ownership uses the parser's allocation invariant that a rule's end token id is start+1. This matters in malformed div compositions whose placeholders interleave; the pass does not treat a crossed neighbouring end token as a new empty pair. The pass is capped at sixteen iterations and is disabled on the literal-U+FFFD recovery surface so token adjacency there remains conservative.

When an invisible-only div is found, its start/end tokens receive the established `vanished` option and its now-invisible interior placeholders are removed from the residual source. When an invisible-only span is found, the pair is removed outright, matching the Span rule's own zero-output empty-atom behavior. No renderer, module implementation, or other parse rule is changed. The pre-correction file is `Tighten.php.before-refcorr84` (SHA-256 `55fa48c0b889ca4f5e7cf79bb30cf4e583b845eeb144929d7c687f688ce28622`).

This is a parser-level correction, not reliance on tidy. The binding one-purify canonical metric is unchanged: live bytes are canonicalized directly and reference bytes after exactly one purifyHtml-equivalent pass. The verifier's canonicalization sanity fixture fails if that purify pass is removed.

## Seam relationship and boundaries

REFCORR82 is a neighbouring seam, not the same mechanism. REFCORR82 recognizes the malformed one-line inner div composition during the Div scan and vanishes both pairs because the reparsed inner body is exactly one stranded end placeholder. This round operates later, after composition, and propagates already-invisible content through balanced containers. The REFCORR82 stranded-end control remains zero bytes. Its former negative bearing on the balanced nested-empty shape is superseded: PROBE-ELEM positively settled that the balanced shape is also live-empty, and the REFCORR82 `control-valid-nested-empty` pin is now a superseded neighbour rather than a nonregression control.

The REFCORR70-era module-body boundary is pinned explicitly: a balanced nested-empty shape inside `[[module CSS]]` remains opaque module body data and is byte-identical. The scored-div boundary is arrangement-specific. The protected boundary is the scored-outer arrangement: `[[div_]]` as the outer container with a nested empty plain div still renders `<div></div>` (`control-scored-outer-nested-empty-boundary`). The reverse A2 arrangement, an attributeless outer div around a scored inner empty div, is not a boundary violation: the solo scored empty div already vanishes at snapshot-104, so its token is settled-invisible and outer suppression is exactly the corrected mechanism. A2 is pinned as `variation-a2-scored-inner-emptydiv`.

The mirror family implied by that arrangement is enumerated and pinned as follows:

A systematic local matrix of six outer arrangements against thirty-three empty/vanishing or close-boundary inner spellings found thirty-six before/after movements. Every matrix movement is pinned either as a correction target or as a labeled variation; no movement contradicted the settled-invisible-input/protected-outer-container story. The audit transcript is lane-local `mirror-matrix-audit.txt`.

- vanished empty divs inside an attributeless outer container: in an outer div the plain inner shape is the 968 correction target and the scored inner shape is the A2 variation; the corresponding inline-crossing plain/scored empty-div inners inside an attributeless outer span are also labeled variations. The reverse scored-outer arrangement is a byte-identical control. An attributed inner empty div remains a visible element and prevents suppression (`control-div-inner-attributed-emptydiv`).
- zero-output Span atoms inside an attributeless outer container: truly empty and whitespace-only plain spans inside a div move; the nested-plain-span shape inside a span is the 1041 correction target, and whitespace-only plain-span and whitespace-only attributed-span arrangements move as variations. A truly empty attributed span remains visible, so it prevents suppression in both reverse arrangements (`control-div-inner-attributed-emptyspan` and `control-span-inner-attributed-emptyspan`). An attributed outer span likewise remains protected (`control-1041-attributed-span`).
- zero-output Size atoms inside an attributeless outer container: empty and whitespace-only size atoms inside a div or span move as variations. Size itself is not an eligible outer container for this correction; the reverse size-outer/empty-span arrangement is byte-identical (`control-size-outer-emptyspan`).
- empty Raw atoms and surviving Comment tokens inside an attributeless outer container: canonical empty `@@@@`, paired empty raws, and empty angle raw `@<>@` move as variations on both the div and span sides; the cross-line empty-raw whitespace composition moves on the span side. The div-side indented-comment arrangement moves as a variation. A comment that is removed before the container scans has no separate composition remnant, while a multiline span around an indented comment still contains visible line-break structure and is a byte-identical control (`control-span-inner-comment-linebreaks`).
- empty inline pairs deleted after the outer container scans: empty teletype, strong, emphasis, underline, superscript, and subscript pairs leave either an empty paragraph shell in a div or an adjacent empty span pair in a span. The div teletype shape is the 970 correction target; the other div-side arrangements and all six span-side arrangements move as labeled variations. Padded teletype (`{{ }}`) is also a settled invisible-inline composition and is pinned separately because it leaves a spacing byte outside the span. Padded strong (`** **`) remains literal, `----` is horizontal-rule/typography surface rather than an empty strikethrough pair, and the tested color spelling remains literal; those non-invisible inners are byte-identical controls.
- Paragraph `divalign_shell` tokens are transparent only as shell wrappers. They do not add a separate mirror movement here because the isolated Divalign token they wrap is itself a visible unfamiliar token to the suppression test; `control-div-inner-empty-divalign` pins that visible-container boundary.

Empty centred paragraphs for findings 974/1153, attributed outer divs/spans, standalone empty paragraphs, text-bearing containers, module bodies, and non-empty nested containers are unchanged.

## Pins

`conformance/refcorr84/` contains:

- `cases.jsonl`: three live-backed correction targets, 36 mechanism variations, and 28 close nonregression controls;
- `captures.json`: exact frozen-capture provenance, hashes, absence readings, and the exact 1041 fragment;
- `expected.json`: exact corrected reference fragments after stripping only the harness driver's trailing-newline padding;
- `before-render.jsonl` and `after-render.jsonl`: movement records for every pinned case;
- `Tighten.php.before-refcorr84`: byte-identical snapshot-104 predecessor;
- `verify_refcorr84.py`: exact source/render/capture pins, absence and fragment oracles, binding one-purify canonical comparison, purify-pass sanity checks, before-replay and movement scope checks, role-inventory checks, token/source mechanism pins, module/scored boundaries, and the snapshot-104 before-copy chain.

The variations cover the targets between paragraphs, triple-nested empty spans, the scored-inner A2 mirror, invisible-only div or span bodies left by vanished divs, empty/whitespace-only span and size atoms, canonical/paired/angle/cross-line empty-raw compositions, surviving comment tokens, and the six deleted empty inline-pair families. Controls cover non-empty divs and spans, attributed or scored outer containers, visible attributed inner containers, standalone empty paragraphs, centred empty paragraphs, already-invisible single empty spans, REFCORR82, module bodies, text-bearing containers, non-eligible size outer containers, visible line-break/comment structure, empty Divalign containers, literal padded-strong/color surface, and the horizontal-rule/typography surface. Controls are reference-behavior pins only; no live agreement is claimed for them except where separately settled.

Final focused pin-verifier output before the full-tree sweep:

```text
REFCORR84 pins: 3 live-backed corrections + 36 mechanism variations + 28 nonregression controls
  source hash pins:              67/67 failures=[]
  expected-render byte pins:     67/67 failures=[]
  frozen capture validity/SHA:   pass failures=[]
  live absence oracle:           pass failures=[]
  exact live fragment oracle:    pass failures=[]
  one-purify canonical fidelity: 3/3 failures=[]
  canonicalization sanity:       pass failures=[]
  correction movement:           3/3 failures=[]
  mechanism variation movement:  36/36 failures=[]
  control byte identity:         28/28 failures=[]
  before-render replay pins:     67/67 failures=[]
  after-render record pins:      67/67 failures=[]
  role inventory:                pass failures=[]
  token/source mechanism pins:   pass failures=[]
  before-copy chain:             sha256=True snapshot-104=True
  evidence caveat:               968/970 are exact absence readings; standalone zero-byte renders are mandated correction targets, while 1041 is exact live fragment evidence
```

## Older-record updates

Because these three findings are now settled, `conformance/refcorr79/` retains their original open rows only under `superseded_empty_element_questions`; 974 and 1153 remain open in that record's original API-unsettled sense even though PROBE-ELEM later closed them as measurement closures. `conformance/refcorr82/` keeps its correction pins intact and marks the balanced nested-empty control as superseded by this round rather than pretending that the older negative bearing still holds.

## Addendum (REFCORR88)

One snapshot-106 nonregression control (`control-size-attributed-div`, `[[div class="x"]]\n[[size large]][[/size]]\n[[/div]]`) was superseded by saved-page live evidence in `Rokurolize/ftml#2251` (`conformance/refcorr88/`), which showed that live Wikidot renders no `<p></p>` shell for empty `[[size]]` inside an attributed div (`<div class="x"></div>`). Historical `expected.json`, `before-render.jsonl`, and `after-render.jsonl` remain untouched; `verify_refcorr84.py` verifies the REFCORR88 expectation for that control.

## Addendum (REFCORR101)

One snapshot-106 nonregression control (`control-scored-outer-nested-empty-boundary`, `[[div_]]\n[[div]]\n[[/div]]\n[[/div]]`, originally an unverified reference-behavior pin) was superseded by saved-page live evidence in `Rokurolize/wikidot-php-reference#95` / `Rokurolize/ftml#2131` (`https://sandbox-for-codex.wikidot.com/ftml-mw03-t5-scored-div-20261208-183238-70b90be7`, page_id `1470239566`, rev `0` / `revision_id=1548884738`) and fixed in `conformance/refcorr101/`: live Wikidot vanishes an attributeless scored `[[div_]]` emptied by a vanished inner `[[div]]` (`""`) via `libtidy`'s `drop-empty-elements`, identically to unscored `[[div]]`. Historical `expected.json`, `before-render.jsonl`, and `after-render.jsonl` remain untouched; `verify_refcorr84.py` verifies `control-scored-outer-nested-empty-boundary` against the REFCORR101 expectation.
