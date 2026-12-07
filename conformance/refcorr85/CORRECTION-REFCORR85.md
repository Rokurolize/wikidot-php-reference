# CORRECTION-REFCORR85: four live-contradicted behaviours (snapshot-108)

REFCORR85 corrects four behaviours where the snapshot-107 reference disagreed
with live Wikidot. It is the reference-first half of the owner ruling of
2026-12-07: the reference is corrected first, and FTML is re-pinned afterwards
against the corrected snapshot. No live Wikidot operation was performed for
this round. All live bytes are the frozen capture from
`/home/roku/.local/state/wikijump/muse-bhl/oc-live-audit-s8-20261207/`.

## Frozen evidence

One saved sandbox page, `ftml-batch-verify-20261207-085913-a1a102d6` (page id
1470224103), revision 0, rev_id 1548854783, saved-source SHA-256
`a1a102d62faba5656c7973880afad659260e96e06e8ff4c218b8fba9cfc6c9f1`, page-content
SHA-256 `ca769b1b021c032115594dc9a9f1e67a1bd81ff263f24240f898dfc6a0c748b0`,
saved-source read-back matched and the page was stable across the double fetch.
The audit's `fourway.json` carries the committed expectation, live, snapshot-107
reference and FTML strings for each of the 14 batched cases; the four case
fragments used here are copied into `captures.json`. The audit classified these
four as class (c): the pin was a faithful copy of the reference, and the
reference itself was what live contradicted.

## The four corrections

### 1. Triple-bracket freelink with a hash-led interior

`text-wiki/Text/Wiki/Parse/Default/Freelink.php`, `process()`.

The snapshot-107 guard was `preg_match('/^#[^ \t]/', $raw)`, so it bailed only
when `#` was followed by a non-space byte. `[[[# a]]]` therefore still formed a
freelink. Live never forms the triple-bracket link when the interior begins
with `#`, with or without a following space: it renders a literal `[`, resolves
the inner `[[# a]]` as an anchor definition (`<a name="a"></a>`) or anchor link
(`<a href="javascript:;">a | L</a>`), and leaves the closing `]` literal.

The guard is now a plain `$raw[0] === '#'` test, folded into the existing
empty/pipe literal bail. The whole audited fragment, including the
double-bracket variants `[[[[# a]]]]` and `[[[[# a | L]]]]`, now matches live
byte-for-byte after the standard one-purify canonical pass. `c2-hash-nospace-triple`
pins the no-space control.

### 2. Two adjacent `[[table]]` openers

`text-wiki/Text/Wiki/Parse/Default/Tableadv.php`, `process()` and
`_tableadvBlock()`.

The REFCORR35 leading-nested-opener branch triggered on any whitespace-only gap,
including zero bytes: it demoted the nested opener and closed the outer table at
the first closer, which left the whole region literal. Live keeps the FIRST
opener literal, opens the table on the SECOND, parses its row/cell, closes on
the first `[[/table]]` and leaves the second closer literal.

The evidenced shape is narrow: an attributeless head and a second plain
`[[table]]` with a zero-byte gap. `process()` now re-emits that shape as the
literal first opener plus a fresh `_scanTableadv()` of its body, so the second
opener opens the table and the outer closer survives literally.
`_tableadvBlock()` rejects the enclosing block for the same shape, so the
last-resort scanner path pairs it identically. The attributed-head REFCORR35
demotion is untouched; `c4-attributed-nested` replays the REFCORR35 S6 shape and
still renders as that round pinned it. `c3-single-table` is the ordinary-table
control.

### 3. Module opener separator length

`text-wiki/Text/Wiki/Parse/Default/Module.php`, `$regex` and the nested-opener
test in `process()`.

The opener grammar used a single `\s` between `module` and the module name.
After `Prefilter::parse()` expands a tab to four spaces, a tab separator leaves
three extra spaces before the name, so the name grammar failed and the block
stayed literal. Live accepts one-or-more whitespace separators: the
tab-separated `[[module\tListPages]]` executed as a real list-pages box, and the
double-space `[[module  CSS]]` produced no visible literal text.

Both opener patterns now use `\s+`. The reference claims both openers as Module
tokens and renders its documented `þmodule ...þ` handoff wire; the visible
module execution (the list-pages box, the CSS style payload) is a serving-layer
surface, the same seam recorded for the 1893 CSS case. The verifier masks that
surface on both sides and asserts the remaining fragment agrees with live, and
separately asserts the two Module token option records (`CSS` with body
`body { color: red; }`, `ListPages` with body `body`). `c5-module-single-space`
pins the single-space control.

### 4. Stored-HTML snippet URL

`text-wiki/Text/Wiki/Render/Xhtml/Html.php` (renderer), with the raw authored
body added to the token options by `text-wiki/Text/Wiki/Parse/Default/Html.php`.

The renderer hardcoded `$conf['src'] = 'https://example.com/'` as a fixed
stand-in. Live emits the page-scoped stored-html URL
`src="/<page-fullname>/html/<sha1>-<token>"`. Every other byte of the 918-byte
audited fragment matched.

The digest is now reproducible exactly: it is SHA-1 over the exact authored
body bytes between the opener's `]]` and the final `[[/html]]`, boundary
newlines included. This was checked against two independent frozen capture
sets: the audit's `99942e96c7967d45f878e4a00f0b1a5f8598e85a` is SHA-1 of
`\n<p>hi</p>\n`, and the REFCORR46/REFCORR51 captures' empty-body digest
`da39a3ee5e6b4b0d3255bfef95601890afd80709` is SHA-1 of the empty string, while
their inline `x` digest is SHA-1 of `x`. The page segment comes from
`vars['pageName']` or the `vars['page']` object, the same lookup Image/File
use.

The live token is a per-store random 64-bit integer: the same body stored twice
gets different tokens (the REFCORR46 line-positions capture shows six
distinct tokens over three bodies). The offline reference therefore uses a
deterministic stand-in, the first 15 hex digits of SHA-256(body) rendered as a
decimal integer. That is a digit-only, non-zero-leading token of at most 19
digits, inside the live token's observed 1-to-20-digit shape. It is documented
in the renderer and in the conformance verifier; the only modelling caveat is
that identical bodies on one page reuse a token where live would mint a fresh
one. `c6-html-inline` and `c7-html-empty` pin the two capture-derived digests
(`x` and the empty body).

The configured `src` override remains available for production; leaving it
null builds the live shape.

## Neighbouring-record re-pins

Because the default `[[html]]` URL is no longer the example.com stand-in,
`conformance/refcorr46/expected.json` and `conformance/refcorr51/expected.json`
were regenerated to the new page-less form `/<empty segment>/html/<sha1>-<token>`.
Their byte pins are reference-behavior pins; their live canonical-fidelity
checks mask the iframe src and still pass unchanged (4/4 and 38/38). Their
captures already carried the real page-scoped live URLs, which is what
confirmed the digest derivation above.

`harness/batch.php` now accepts an optional per-case `page` unix name, mirroring
`harness/batch-census-jp.php`, so the conformance case can supply the captured
page segment.

## Pins

`conformance/refcorr85/` contains:

- `cases.jsonl`: four live-backed `correction` cases, two `variation` cases
  (the two digest controls that move with the new default `src`), and five
  `control` cases, each with its exact source SHA-256;
- `captures.json`: the frozen capture provenance and hashes, plus the raw and
  tidy live fragments for the four audited cases (revision 0 cited above);
- `expected.json`: exact reference renders after stripping only the batch
  driver's trailing-newline padding;
- `before-render.jsonl` and `after-render.jsonl`: the snapshot-107 predecessor
  renders and the corrected renders for every pinned case;
- `verify_refcorr85.py`: source SHA-256 pins, role inventory, capture
  provenance and hashes, predecessor-copy and `snapshot-107` tag-chain checks,
  exact byte pins, before/after replay and movement-scope checks, libtidy
  live-fidelity checks for a1/a2, the masked module-seam check and Module
  token inventory for a3, and the page segment, SHA-1 digest, token-shape and
  token-masked whole-fragment check for a4;
- `*.before-refcorr85`: byte-identical snapshot-107 predecessors of the six
  changed files.

Verifier output on this tree:

```text
REFCORR85 pins: 11 cases (4 correction + 2 variation + 5 control)
  source SHA-256 pins:          11/11
  capture provenance/hashes:    4/4 live fragments
  predecessor + tag chain:      6/6 at snapshot-107
  expected-render byte pins:    11/11
  before/after replay records:  11/11
  movement scope:               pass (4 correction + 2 variation moved; 5 controls identical)
  live tidy agreement (a1/a2):  2/2
  live module seam (a3):        pass; module tokens 2/2
  live stored-html URL (a4):    pass; page segment + SHA-1 exact, token masked
```

## Validation

Runtime: PHP 8.6.0 CLI with FFI, libtidy 5.8.0, Python 3; the live-fidelity
checks use the audit's `libtidy_wikidot.so` binding.

Focused round verifier, from the repository root:

```sh
python3 conformance/refcorr85/verify_refcorr85.py
```

Full tree-enumerated verifier sweep (`rg --files conformance | rg '(^|/)verify_[^/]*\.py$'`,
run with a per-script timeout): 60 scripts, 60 pass, zero failures. The sweep
includes this round, the nested `conformance/table/tableadv/` Tableadv
verifiers, and REFCORR46/REFCORR51, whose expected byte pins were re-pinned
above.
