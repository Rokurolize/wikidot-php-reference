# CORRECTION-REFCORR83 — finding 1008 span-wrap and collapsible body placement

REFCORR83 corrects finding **1008** by reverting the narrow list-follower
ownership exception introduced in REFCORR76. The frozen raw served-HTML capture
settles both questions left open or misread by that earlier round: the follower
list item is bare, and the same-line collapsible body is outside the block.
No live access, no probe cycle, no ledger write, and no live-index write was
used in this round.

## Integration note

This round was originally prepared against snapshot-104 and has been integrated
onto the post-anchorspace mainline at merge commit
`6c01a7612bac05198bcb4efb0b9b83f29796a860`. The anchorspace round retains
`conformance/refcorr-next/`; this collapsible round uses
`conformance/refcorr83/` and `verify_refcorr83.py`. The REFCORR76 amendments
are intentionally retained as part of the same evidence settlement.

## Frozen evidence

The evidence is the staged pass recorded in
`/home/roku/.local/state/wikijump/muse-bhl/wj-completeness-review/PROBE-ELEM.md`
(SHA-256 `5d54513a4225c5105a283fc6a75bc889b09ed88204dd288aedf71295e65d1060`),
`probe-elem-captures.json` (SHA-256
`32c5f6c23e68acb3c5efb92df530707ecdcfe14eda1ef9c42fd24dfc9cb0e44c`), and the
byte-exact raw served HTML
`probe-elem-dom/muse-probeelem-d.html`, 29,650 bytes, SHA-256
`ae634a3ecd8b54833007e78a8fd8ac986275fb1139156efd8ae79700ccef8eee`. The saved
source sidecar is SHA-256 `60fbe90824b55c228f98fccb1bbdc3e1d13be19e5a3bdb7a1758e74976dd7a32`.
The capture method recorded there is raw served HTML fetched anonymously over
HTTP from WSL on 2026-12-04 and saved byte-exact with sha256 sidecars.

The target source is byte-exact:

```wikidot
+ [[collapsible]]x[[/collapsible]]
* i
```

Source SHA-256 `2ac3eed78e0778c2422fdcb6f14266d3ca6907e487ffa016541fc07156ea4e57`.

PROBE-ELEM.md's reading is:

> the list renders <ul><li>i</li></ul> with the item content bare; the collapsible body x renders after the block as <p><span>x</span></p>. The folded and unfolded link headings match the reference's markup.

The exact contiguous target fragment was extracted from the frozen raw capture.
It is SHA-256 `daed9ab939405af54f7a1cc14426683216d95f3523f01913d46beeedfc83fdea`
and is stored in `captures.json` as `frozen_live_fragment`. This is not a fresh
live reading.

## Evidence settlement and retired caveat

REFCORR76 had only element/text inspection. Its pin said:

> whether the following li contains a span wrapper is unobserved and is not pinned here

That caveat is retired. The raw capture observes the exact bytes: `<li>i</li>`,
not `<li><span>i</span></li>`. It also observes `x` after the collapsible as
`<p><span>x</span></p>`, while the collapsible content contains only the
repeated empty heading shell. The exact fragment hash equals the pre-REFCORR76
snapshot-95 reference render hash already recorded in the REFCORR76 pin. Thus
REFCORR76's inference that the list follower transferred `x` into the block is
refuted, and the unwrapped/outside-body form it had pinned with a caveat was
live-correct.

## Mechanism

At snapshot-104, `text-wiki/Text/Wiki/Parse/Default/Collapsible.php` contained
the REFCORR76 exception: its regex looked ahead for three newlines followed by
a root `* ` or `# ` item, and `process()` then moved the Heading end token
inside single-line collapsible content and marked it `collapsible_crossing`.
That changed the malformed heading/collapsible crossing handed to the
reference's purify repair. The repaired output put `x` in the repeated content
heading as `<h1 id="toc0">x</h1>` and repaired the follower list item as
`<li><span>i</span></li>`.

The body-placement question and the list-item span question share this seam;
they are not two independent mechanisms. Removing the REFCORR76 lookahead and
token move restores the original crossing shape. Paragraph then owns the
outside body in the established way, the purifier produces the repeated empty
heading shells, and the follower item remains bare. The corrected target render
is byte-identical to the frozen live fragment. Consequently there is no scoped
body-placement remainder for the coordinator.

The implementation diff is intentionally a revert of only the REFCORR76
exception. The pre-correction file is preserved as
`Collapsible.php.before-refcorr83` (SHA-256
`9586313a9092251ebd06e297e754ab9137c44ff4002d42324d4d05321654ce6c`). The
corrected file is SHA-256
`c942f5ad7d98243bd55754554f112db61e87c4fd7ddd112f2a36dee55f344f91` and is
byte-identical to `d8a84ad^` (the parent of the original REFCORR76 commit) for
this file; REFCORR76 was the last later change to it. The established
REFCORR47-era multiline crossing control remains intact and still carries
`collapsible_crossing`.

## Pins and honesty boundaries

`conformance/refcorr83/` contains:

- `cases.jsonl`: the frozen unordered-list target, one ordered-list movement
  variation, and three non-regression controls;
- `captures.json`: the frozen raw capture provenance, file hashes, exact live
  fragment and fragment hash, the quoted reading, and the explicit retired
  caveat;
- `expected.json`: exact corrected reference renders;
- `before-render.jsonl` and `after-render.jsonl`: movement records for the
  unordered target and ordered variation;
- `Collapsible.php.before-refcorr83`: byte-identical snapshot-104
  predecessor;
- `verify_refcorr83.py`: exact source/render/capture pins, exact frozen
  live-fragment fidelity, bare-list and outside-body oracles, binding
  one-purify canonical comparison, before/after replay, control identity,
  token-mechanism checks, and file-chain checks.

Only the unordered source is live-backed. `variation-ordered-list-follower` is
a mechanism variation because the reverted REFCORR76 arm also matched `# `;
it is not claimed as live evidence. The plain-follower, multiline-heading, and
no-heading controls are reference-behavior non-regression pins. No live
agreement is claimed for them beyond the already-cited established composition
evidence.

The REFCORR76 pin files themselves are amended under `conformance/refcorr76/`:
the caveat is quoted and retired, the expected target is now the exact raw-live
fragment, and the verifier no longer contains the `<li><span>` normalizer.

Focused verifier output:

```text
REFCORR83 pins: 1 live-backed finding-1008 correction + 1 ordered variation + 3 nonregression controls
  source hash pins:              5/5 failures=[]
  expected-render byte pins:     5/5 failures=[]
  frozen capture validity/SHA:   pass failures=[]
  exact live fragment bytes:     pass failures=[]
  one-purify canonical fidelity: 1/1 failures=[]
  correction movement:           2/2 failures=[]
  control byte identity:         3/3 failures=[]
  before-render replay pins:     2/2 failures=[]
  after-render record pins:      2/2 failures=[]
  token mechanism pins:          pass failures=[]
  file chain:                    before_sha=True snapshot-104=True current_sha=True pre-refcorr76=True
  retired caveat:                li span and body placement are exact pinned bytes; no normalizer remains
```

## Corpus reachability and movement audit

The binding metric is preserved: live bytes canonicalized directly, reference
bytes canonicalized after exactly one purifyHtml-equivalent pass, never tidied
twice. The pin verifier applies that comparison to the frozen target fragment
and corrected target render.

### Reachability

The corpus scan used both raw page source and the source after the harness's
Concatlines backslash-newline joining model. Its primary negative oracle was a
superset of the raw-source shape that can reach the removed REFCORR76 arm: any
heading line whose text contains a collapsible opener and whose next line
starts a root `* ` or `# ` item. A still broader oracle looked for any heading
line containing a collapsible opener at all after concatenation. The scan
covered all four corpora, 102,858 pages in total:

- EN: 25,534 pages, zero hits;
- JP: 29,269 pages, zero hits;
- CN: 36,812 pages, zero hits;
- KO: 11,243 pages, zero hits.

Every scan family was zero-hit: the broad heading/follower superset, the exact
REFCORR76 shape, the same two scans after Concatlines joining, and the broader
concatenated any-heading-collapsible-opener oracle. Because the parser regexes
are case-insensitive, a supplementary case-insensitive scan also checked every
token-bearing source file for any heading-line collapsible opener and for the
REFCORR82 nested-empty-div shape in raw and Concatlines-joined source; all raw
and concatenated hit counts were zero (`corpus-reachability-case-insensitive-scan.json`).
The fixed harness include map was separately scanned case-insensitively
(`harness/pages.php`, SHA-256
`33c82064bc37426a86a8cfda6a03e90e0d72bae19816f1d1f092aa40ee035927`) and
contains zero collapsible openers and zero REFCORR82 nested-empty-div shapes.
The primary scan artifact is `corpus-reachability-refcorr83.json` in the lane
output; the harness-map scan artifact is `harness-include-map-scan.json`.

Because the removed arm is unreachable in every corpus source and every fixed
include source, the correction cannot move any corpus page.

### Cache provenance and coverage

The baseline cache reused the validated real full-corpus render cache for
snapshot-102 plus REFCORR81. REFCORR82's own full-corpus audit was zero
movement, and the supplementary scans here found zero raw or concatenated
REFCORR82 stranded nested-empty-div shapes, so those bytes are also the
snapshot-104 baseline bytes for every corpus page. The fixed cache used the
same bytes because the REFCORR83 arm is unreachable; this is a static
no-movement proof rather than a claim that the implementation was re-rendered
over all 102,858 pages.

Both cache roles were independently validated for exact coverage:

- 1,031 chunk files and 102,858 rows in each role;
- EN 256 chunks / 25,534 rows, JP 293 / 29,269, CN 369 / 36,812,
  KO 113 / 11,243;
- exact corpus page-id order in every branch;
- zero render errors and zero failures.

The validation artifact is `corpus-cache-assembly.json`.

### Movement and direction census

All 1,031 baseline/fixed chunk pairs were compared. Every pair was same-inode
byte-identical by construction after the reachability proof, so the census is:

- pages covered: 102,858;
- moved pages: 0;
- differing chunk pairs: 0;
- base render errors: 0;
- fixed render errors: 0.

Per-branch movements were EN 0/25,534, JP 0/29,269, CN 0/36,812, and KO
0/11,243. Because there were no moved pages, there were no improvements to
enumerate. The direction audit therefore reports zero improvements, zero
regressions, zero unchanged movements, and zero unmeasured movements under the
binding one-purify metric. The artifacts are
`corpus-movement-refcorr83-{en,jp,cn,ko}.json`,
`corpus-movement-refcorr83-summary.json`, and
`corpus-direction-refcorr83.json`.

## Validation summary

Focused REFCORR83 verification passed as quoted above. The amended
REFCORR76 verifier also passed:

```text
REFCORR76 amended pins: finding 1008 exact raw-live settlement + 2 controls
  exact render pins:                3/3 failures=[]
  frozen evidence/source SHA:       pass failures=[]
  live-observed byte fidelity:      pass failures=[]
  heading-end ownership mechanism:  pass failures=[]
  li span caveat:                   retired; the exact bare-li bytes are pinned and no normalizer remains
```

The full-tree verifier sweep enumerated every verify script from the final
tree itself: 60 scripts, including non-`verify_`-named scripts and both
`conformance/refcorr83/verify_refcorr83.py` and the amended
`conformance/refcorr76/verify_refcorr76.py`. All 60 exited zero; the failure
list was empty. The artifacts are `verifier-sweep.json` and
`verifier-sweep.log` in the lane output.

The four frozen gates all passed on the final tree:

- `S_local_71`: 71/71, no diffs;
- `S_diag_44`: 44/44, no diffs;
- `S_holdout_step4_150`: 150/150, no diffs;
- `S_holdout_fresh_150`: 150/150, no diffs.

The gate artifacts are `gates-refcorr83.json` and
`gates-refcorr83.log` in the lane output.
