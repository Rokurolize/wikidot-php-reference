# CORRECTION-REFCORR76 — heading-line collapsible ownership before a list follower

REFCORR76 corrects the ownership of finding **1008**. It uses only frozen
sandbox evidence selected by the shared routing record; no new live probe cycle
and no production access was used.

## Evidence boundary

The measured source is byte-exact:

```wikidot
+ [[collapsible]]x[[/collapsible]]
* i
```

SHA-256 `2ac3eed78e0778c2422fdcb6f14266d3ca6907e487ffa016541fc07156ea4e57`.
The frozen grouped probe page `muse-probe-t31-c` records live as the same
collapsible heading/link `+ show block`, content `x`, followed by list item
`i` (bullet rendered as a black square). This is element/text inspection, not
raw outerHTML. It therefore pins ownership, not a raw live byte string. In
particular, whether the following `<li>` contains a `<span>` wrapper is
unobserved; the verifier normalizes that question and does not pin it.

At snapshot-95 the reference served the collapsible content as an empty repeated
heading, placed `x` in a sibling paragraph after the collapsible, and then
served the list. That contradicted the frozen ownership observation.

## Correction

The Heading rule has already replaced a sole heading-line collapsible with
heading start/end tokens around the pair before Collapsible runs. In the
single-line body case the heading-end placeholder therefore follows the
collapsible closer. Paragraph then sees the same-line body `x` as an ordinary
text run and wraps it. The serving repair consequently keeps `x` outside the
collapsible and leaves the repeated content heading empty.

The frozen evidence says that when this exact heading-wrapped pair is
immediately followed by a root list item, the same-line body belongs inside the
collapsible content instead. The correction is intentionally narrow:

- the token before the opener must be a Heading start token;
- the token after the closer must be the corresponding Heading end token;
- the collapsible body must be a non-empty single line;
- the immediate follower after the original heading line ending must be a root
  unordered or ordered list marker.

At Collapsible parse time the first two conditions are visible as token
placeholders. The newline shape used for the follower test is parse-stream
shape, not a second parse of raw source: Heading's replacement contributes two
newlines before the original line ending, so the immediate continuation is
three newlines followed by `* ` or `# `. When all conditions hold, the rule
moves the Heading end placeholder ahead of the collapsible end token and marks
it `collapsible_crossing`. The existing Paragraph suppression for that marked
crossing run then leaves `x` unwrapped rather than making it a paragraph. The
one-purify serving frame redistributes that bare run into the repeated content
heading. The frozen live evidence itself pins only the ownership fact visible
in the probe: `x` is inside `div.collapsible-block-content`, while the
following list remains outside the collapsible. The repeated-heading placement
is the reference implementation's measured repair frame, byte-pinned here as a
regression expectation rather than claimed as raw live evidence.

This is an extension of the REFCORR47 heading-crossing mechanism, not a
renderer byte patch and not a broad reordering of collapsible content. The
ordered-marker arm is not independently measured by finding 1008; it is kept in
the same follower family because ordered and unordered markers are both the root
List rule at this parse stage and REFCORR47 measured their agreement for
collapsible structural repair. The plain-text-follower and multiline-heading
controls keep their established reference behavior.

## Pins

`cases.jsonl` holds three byte-exact sources:

- `1008-heading-collapsible-list-follower` — the frozen finding source;
- `control-plain-follower` — an immediate plain-text follower specificity
  control;
- `control-multiline-heading` — the existing multiline heading composition
  regression control.

The two controls are not fresh evidence and do not spend access; both shapes are
cells in the immutable byte-verified REFCORR47 composition matrix.

`expected.json` pins the corrected reference render. `captures.json` preserves
the frozen evidence path, capture key, source hash, live ownership observation,
validity flags, snapshot-95 divergence, and the unobserved `<li><span>` caveat.
`verify_refcorr76.py` checks exact normalized reference renders, frozen source
hash fidelity, the live-observed ownership polarity, the heading-end ownership
mechanism, and the explicit `<li><span>` non-pin. All three exact render pins
and all evidence/mechanism checks pass locally.
