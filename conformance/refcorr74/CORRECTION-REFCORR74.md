# REFCORR74: empty anchors, anchor/bold interaction, parenthesized interwiki fragments, and URL-space encoding

Status: corrected implementation in this branch; conformance pins added in this directory.

## Scope and evidence discipline

This correction uses only the immutable sandbox captures frozen on 2026-11-29 in
`/home/roku/.local/state/wikijump/muse-bhl/lanes/probe-t5-adjudicate/probe-captures-20261129.json`.
No new live probe cycle, production access, probe-page edit, or probe-page recapture is part of this
correction. The frozen capture method exposed element type/text/href and page-content text but not raw
`outerHTML`; this is therefore an element-inspection pin family, not a fabricated byte-for-byte live
`outerHTML` claim. Saved-source bytes are nevertheless independently pinned by UTF-8 SHA-256 in
`captures.json`.

The reference-side verifier still applies the landing-bar normalization discipline to each corrected
reference output: render bytes are pinned exactly, then passed through exactly one purifyHtml-equivalent
pass and canonicalized before checking the live-observed structure.

## Corrected findings

| finding | frozen live element facts | correction mechanism |
| --- | --- | --- |
| 971 | `[[a]]\n[[a]]\n[[/a]]\n[[/a]]` forms two empty anchors; the surplus close and separating whitespace are consumed; nothing visible remains | Empty `[[a]]` opener multiplicity is collapsed when followed only by matching/surplus empty `[[/a]]` closers; each opener emits exactly one empty anchor pair and the close run is consumed. |
| 1043 | `[[a]][[a]][[a]][[/a]][[/a]][[/a]]` forms three empty anchors | Same empty-anchor multiplicity mechanism as 971. |
| 1084 | `**[[a]]**z[[/a]]` forms one link with empty href and text `z`; `**` forms no bold | When a `**` body consists only of an anchor-start token, the marker is not allowed to swallow that start token as an empty bold body. The anchor start remains available for normal anchor pairing, so the following `z` becomes its text. |
| 1030 | `**[[a]] [[/a]]y**` forms one bold element containing an empty anchor followed by bold text `y` | A second-stage strong pass recognizes a leading whitespace plus complete empty anchor token pair inside a bold body and emits bold delimiters around the whole body. This is the opposite directional interaction from 1084. |
| 1044 | `[a:b( x]` consumes the opening bracket/interwiki prefix and closing bracket, leaving plain visible `x` | The interwiki target character class accepts `(`, so `[a:b( x]` tokenizes as a described interwiki form with target `b(` and label `x`. The established unknown-site rendering path emits only the label text, consuming the brackets and prefix rather than leaving them literal. |
| 1136 | `[[[http://x label]]]` forms one link whose text is `http://x label` and whose href is `http://x%20label` | Freelink URL construction percent-encodes ASCII spaces in the URL while preserving the unencoded label text. |

## Shared mechanism statement

Findings 971 and 1043 are one shared empty-anchor multiplicity/surplus-close mechanism. Findings 1084
and 1030 are paired but opposite bold/anchor interactions and are implemented separately because their
token shapes differ: 1084 prevents a lone anchor-start token from becoming an empty bold body, whereas
1030 recognizes a complete empty anchor pair at the start of a bold body. Finding 1044 is the bracket /
interwiki consumption correction. Finding 1136 is the URL-space percent-encoding correction.

## Pin and verifier

- `cases.jsonl` — exact six input sources.
- `expected.json` — exact corrected reference render bytes, excluding only the batch harness's final
  newline padding as in prior REFCORR verifiers.
- `captures.json` — frozen evidence rows, source hashes, element-level observations, and capture-file
  provenance.
- `verify_refcorr74.py` — one shared verifier covering all six findings. It checks exact corrected
  render bytes, frozen saved-source hashes, one-pass purify canonicalization, and the live-observed
  structural facts above. It does not claim access to unavailable live `outerHTML` bytes.

Final verifier output is expected to report all four pin families as `6/6` with empty failure lists.
