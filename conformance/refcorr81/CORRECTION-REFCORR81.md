# CORRECTION-REFCORR81: Raw-residue angle-raw segmentation

REFCORR81 corrects the interaction between double-`@@` residue and the universal escaping form `@<...>@` behind PROBE31O findings 1092, 1098, and 1101-b. Finding 1101-a was already correct at snapshot-102 and is pinned only as a measurement closure. No live probe cycle or production read was spent.

## Frozen evidence

The evidence is the frozen full-`outerHTML` DOM capture of `sigma10-jp-test/muse-probe31o-a` recorded in `/home/roku/.local/state/wikijump/muse-bhl/wj-completeness-review/PROBE31O.md` and `/home/roku/.local/state/wikijump/muse-bhl/wj-completeness-review/probe31o-captures.json` (full page SHA-256 `98c390f4b33744d7e7dfa272913c7aa6e72886eb905f5b7757d9e37b253450d1`). The four single-line element readings are exact captured element HTML, not visible-text inference:

| finding | source | live fragment | disposition |
|---|---|---|---|
| 1092 | `@@x@@@@<<>>@@` | `<p><span style="white-space: pre-wrap;">x</span>@<span style="white-space: pre-wrap;">&lt;&gt;</span>@</p>` | corrected |
| 1098 | `@@@@<<>>@@` | `<p>@@@<span style="white-space: pre-wrap;">&lt;&gt;</span>@</p>` | corrected |
| 1101-a | `@<<>>@@` | `<p><span style="white-space: pre-wrap;">&lt;&gt;</span>@</p>` | measurement closure, already correct |
| 1101-b | `@@@<<>>@` | `<p>@@<span style="white-space: pre-wrap;">&lt;&gt;</span></p>` | corrected |

The neighboring G2 rows are non-regression controls: `<b>@@x@@</b>` remains `<p>&lt;b&gt;<span style="white-space: pre-wrap;">x</span>&lt;/b&gt;</p>` and `<br>@@@@x@@` remains `<p>&lt;br&gt;x@@</p>`.

## Mechanism

The snapshot-102 scanner recognized an angle raw only when its opening `@` was not preceded by another `@`, apart from the narrow REFCORR37 three-byte-closer boundary. That left two residue classes stranded:

1. In `@@x@@@@<<>>@@`, the first two bytes of the four-byte closer close the `x` raw. Live treats the final surplus byte of that residue as the opener of the complete angle raw; only the earlier surplus byte remains literal. REFCORR37 had already established this token-boundary behavior for a one-byte surplus (`@@x@@@<...>@`), but the implementation did not generalize it to multi-byte surplus residue.
2. In `@@@@<<>>@@` and `@@@<<>>@`, the opening run is not owned as an ordinary double-`@@` span in the live segmentation. Its final byte instead pairs with the following `<` when that angle raw is complete on the line, and the preceding bytes are literal `@` text. Thus the four-byte cancellation residue in 1098 surfaces as three literal `@` bytes plus the angle raw, and the unclosed three-byte residue in 1101-b surfaces as two literal `@` bytes plus the angle raw.

The correction keeps ordinary double-`@@` ownership intact. A two- or three-byte opener with a syntactically valid later `@@` closer still forms the established double-raw shape, so the local controls `@@<<>>@@` and `@@@<<>>@@` are byte-identical before and after. An earlier ordinary double-raw opener also continues to own angle bytes inside its body (`@@foo @<x>@ bar@@`), and an earlier angle raw continues to own interior `@@@@` (`@<@@@@>@`). Runs of four or more are cancellation residue rather than ordinary openers for this overlap decision; shorter runs are treated as residue only when no valid double-raw closer owns them.

This is not a `<<>>` special case. The scanner asks whether the byte after an `@` is `<` and whether a `>@` close exists before the next newline. Entity decoding, raw escaping, Typography, Tighten, and all renderers are unchanged.

## Pins and validation

`conformance/refcorr81/` contains:

- `cases.jsonl`: the four live-backed G1 shapes, two live-backed G2 controls, eight scope controls, and four local mechanism variations;
- `captures.json`: exact frozen live fragments and provenance for the six live-backed rows;
- `expected.json`: exact corrected reference bytes after stripping only the harness driver's trailing newline padding;
- `before-render.jsonl` and `after-render.jsonl`: movement records for the corrections, measurement closure, and mechanism variations;
- `Raw.php.before-refcorr81`: byte-identical snapshot-102 predecessor;
- `verify_refcorr81.py`: exact source/render/capture pins, exact live-fragment equality, binding one-purify canonical comparison, before-replay and movement scope checks, token-mechanism checks, and the snapshot-102 before-copy chain.

The local mechanism variations are explicitly harness-derived, not new live evidence: unowned two-, three-, and four-byte runs before a complete angle raw, and a four-byte closer surplus before `<z>`. The two valid ordinary-owner overlap controls are scope controls, likewise not claimed as new live measurements.

Final focused verifier output before the full-tree sweep:

```text
REFCORR81 pins: 3 corrections + 1 measurement closure + 2 G2 nonregression controls + 8 scope controls + 4 mechanism variations
  source hash pins:              18/18 failures=[]
  expected-render byte pins:     18/18 failures=[]
  frozen capture validity/SHA:   6/6 failures=[]
  exact live fragment bytes:     6/6 failures=[]
  one-purify canonical fidelity: 6/6 failures=[]
  correction movement:           3/3 failures=[]
  measurement closure:           pass failures=[]
  control byte identity:         10/10 failures=[]
  mechanism variation movement:  4/4 failures=[]
  before-render replay pins:     8/8 failures=[]
  after-render record pins:      8/8 failures=[]
  token mechanism pins:          pass failures=[]
  before-copy chain:             sha256=True snapshot-102=True
```

The binding comparison is preserved exactly: frozen live bytes are canonicalized directly, while reference bytes are canonicalized after exactly one purifyHtml/libtidy-equivalent pass, never tidied twice. No additional normalization or masking is used for these fragments.

## Full-corpus landing-bar result

After the pin verifier, the full tree sweep enumerated 57 verifier scripts with zero failures. Frozen gates were exact: S_local_71 71/71, S_diag_44 44/44, S_holdout_step4_150 150/150, S_holdout_fresh_150 150/150. Full EN/JP/CN/KO corpus coverage was exact in baseline-equivalent and fixed caches (1031 chunks, 102,858 rows, zero render errors each). All 1031 chunk pairs compared byte-for-byte identical: 0 movements, hence 0 improved, 0 regressed, and 0 unmeasured moved pages.
