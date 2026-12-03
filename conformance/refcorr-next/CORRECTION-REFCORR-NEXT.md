# CORRECTION-REFCORR-NEXT: anchor-edge space after an unterminated strong marker

REFCORR-next corrects finding **1024** from the frozen PROBE-ELEM evidence: for source `[[a]]** [[/a]]y`, live serves `<p><a href="">**</a> y</p>`. The `**` bytes are inside the empty-href anchor and the single space is outside it, after `</a>` and before `y`. No live probe cycle, production read, sandbox write, live index read, or ledger write was used for this correction.

## Frozen evidence

The evidence is the raw served HTML capture of `sigma10-jp-test/muse-probeelem-d`, frozen on 2026-12-04 and recorded in:

- `/home/roku/.local/state/wikijump/muse-bhl/wj-completeness-review/PROBE-ELEM.md`
- `/home/roku/.local/state/wikijump/muse-bhl/wj-completeness-review/probe-elem-captures.json`
- `/home/roku/.local/state/wikijump/muse-bhl/wj-completeness-review/probe-elem-dom/muse-probeelem-d.html`

The full served HTML is 29,650 bytes with SHA-256 `ae634a3ecd8b54833007e78a8fd8ac986275fb1139156efd8ae79700ccef8eee`. The saved page source SHA-256 is `60fbe90824b55c228f98fccb1bbdc3e1d13be19e5a3bdb7a1758e74976dd7a32`; the exact target source SHA-256 is `d8b738951ee986af36877e4dc8166a54e2ad440d5b81af227d4521d66c5ca54e`. The exact live fragment is:

```html
<p><a href="">**</a> y</p>
```

Its UTF-8 SHA-256 is `77d4467e451a58dc46d36ef37dd070d451d270f62c2052fe442c80f44ea05cc2`. In the captured `#page-content`, that fragment occurs exactly once between `<p>PROBED-1024-ABOVE</p>` and `<p>PROBED-1024-BELOW</p>`.

At snapshot-104 (`9ba2cc8b3fc9d5147fdc95fe02a03e8223223ebc`) the reference rendered `<p><a href="">** </a>y</p>`: the space was inside the anchor and there was no space before `y`.

The same frozen pass also settles finding **1085**: source `[[a]]**[[/a]]**y` renders `<p><a href=""></a>y</p>` on both live and the reference. That shape is pinned here as an exact live-backed non-regression control from `muse-probeelem-c` (full served HTML SHA-256 `2c5f9b29b0f9d6bf3c01079a52e5ace81c0615ba30765616c814ba1bb738b789`, fragment SHA-256 `610ec037e42fc898a45d54bab68c395877b8fa8f830f2d80f8b51a9a6814adca`).

## Mechanism

Anchor parsing already hoists horizontal whitespace at pair boundaries: a trailing space or tab is removed from the anchor body and re-emitted outside the closing token when the following byte is non-whitespace. REFCORR41 added a narrow exception for a trailing block-marker line (`* `, `# `, definition-list, center, heading, or blockquote forms), because those block rules must still see their marker space when an anchor crosses a block boundary.

The target body is exactly `**` plus one trailing space. The block-marker exception treated the start of the anchor body as if it were a source line start, so inline `** ` was misclassified as a nested list marker edge and the ordinary trailing-space hoist was suppressed. The correction stays in `text-wiki/Text/Wiki/Parse/Default/Anchor.php`: when the pre-horizontal-trim body is solely an inline, unterminated strong marker with trailing horizontal whitespace, and no later `**` occurs anywhere in the remaining source, the block-marker exception does not apply and the existing boundary-space hoist runs. Renderers and the Strong rule are unchanged.

The guard is deliberately conservative:

- it applies only to the exact strong-edge body class, not to ordinary trailing text;
- it does not apply when any later `**` remains in the source, so the terminated-neighbor shapes keep their prior bytes;
- it does not apply to a scored-anchor body whose leading newline strip makes `** ` the start of a real source line;
- true list and heading marker-edge shapes keep their REFCORR41 behavior byte-for-byte;
- finding 1085 and the REFCORR74 anchor/strong interactions are byte-identical before and after.

Finding **1027** (`[[a]]** [[/a]] y**`) is intentionally not moved. REFCORR79's browser-level closure says its visible text is literal `** y**` with no bold, while explicitly leaving the ownership of the space open. Treating the target mechanism as applying indiscriminately to that terminated shape would contradict the visible pin, so this round preserves the existing 1027 bytes as a non-regression control rather than claiming a new live measurement for it.

## Pins

`conformance/refcorr-next/` contains:

- `cases.jsonl`: the live-backed target, the live-backed 1085 control, three harness-derived mechanism variations, and ten close non-regression controls;
- `captures.json`: exact frozen live fragments, full-page/page-source/fragment SHA-256 values, marker-context evidence, and provenance for findings 1024 and 1085;
- `expected.json`: exact corrected reference fragments after stripping only the harness driver's trailing newline padding;
- `before-render.jsonl` and `after-render.jsonl`: movement records for the target and the three mechanism variations;
- `Anchor.php.before-refcorr-next`: byte-identical snapshot-104 predecessor, SHA-256 `dcb980c6feb0596fcf18a084986988bdcb631e14bd7e20cfc320d18a7fc3d647`;
- `verify_refcorr_next.py`: exact source/render/capture pins, frozen-context checks, exact live-fragment equality, binding one-purify canonical comparison, canonicalization-boundary disclosure, before-replay and movement scope checks, mechanism guard checks, and the snapshot-104 before-copy chain.

The mechanism variations are harness-derived only: a tab edge, a two-space edge, and the scored-anchor spelling of the same inline shape. They are not claimed as live evidence. The controls cover the settled 1085 shape, terminated neighbor 1027, split-link neighbor 1028, REFCORR74 findings 1084 and 1030, a leading-space strong-edge neighbor, a following-line strong terminator, ordinary trailing-space hoisting, true list/heading marker edges, and the scored line-start strong-edge boundary.

Focused verifier output:

```text
REFCORR-NEXT pins: 1 live-backed correction + 1 live-backed nonregression control + 3 mechanism variations + 10 close controls
  source hash pins:              15/15 failures=[]
  expected-render byte pins:     15/15 failures=[]
  frozen capture validity/SHA:   2/2 failures=[]
  frozen live context oracle:    pass failures=[]
  exact live fragment bytes:     2/2 failures=[]
  one-purify canonical fidelity: 2/2 failures=[]
  canonicalization boundary:     pass failures=[]
  correction movement:           1/1 failures=[]
  mechanism variation movement:  3/3 failures=[]
  control byte identity:         11/11 failures=[]
  before-render replay pins:     4/4 failures=[]
  after-render record pins:      4/4 failures=[]
  mechanism scope pins:          pass failures=[]
  before-copy chain:             sha256=True snapshot-104=True
  evidence caveat:               one purify pass redistributes this edge space, so exact frozen fragment bytes are the binding target pin
```

## Honesty boundaries

The binding corpus metric is unchanged: frozen live bytes are canonicalized directly, while reference bytes are canonicalized after exactly one purifyHtml/libtidy-equivalent pass, never tidied twice. For this particular edge-space shape, that canonical metric is intentionally disclosed as non-discriminating: one purify pass redistributes the space in the old reference fragment to the live side of the anchor boundary, so the old and corrected fragments have the same canonical census. The correction therefore relies on the exact frozen raw served fragment bytes, not on the weaker canonical comparison alone.

REFCORR79 did not close finding 1024's whitespace ownership; it explicitly carried that question as open. Its visible-reading closure remains valid. Because its snapshot-era exact reference byte pin is superseded by this correction, `conformance/refcorr79/verify_refcorr79.py` now treats the 1024 byte row as superseded while continuing to enforce the 1085, 1027, and 1028 current-tree byte pins and all frozen visible-reading oracles. No REFCORR79 evidence file is rewritten.

This round does not settle any other empty-element finding, does not claim the whitespace ownership of 1027, and does not broaden the Strong parser's cross-anchor behavior. A future live raw-byte capture for 1027 or a live counterexample showing a true nested-list interpretation of the target shape would reopen this boundary.
