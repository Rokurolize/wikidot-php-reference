# REFCORR73 — colon-term × empty-footnote family: three measurement closures

## Status

REFCORR73 pins findings **1164, 1166 and 1167** as measurement closures. No PHP
source is changed: at snapshot-93 the reference already agrees with live on all
three, and on every control probe. The parity chat's REFCORR-CANDIDATE
classifications for 1166 and 1167 are therefore closed by measurement, not by a
parser correction. 1165 is GENUINE on the FTML side and is out of this lane's
scope; the shared plain-term control here independently confirms the reference's
bare `1.` footer is the live-consistent reading.

## Probe evidence

Shared live index consulted before live access (`index-consultation.json`,
16,550 rows): 1164 has a settled source-hash-exact capture; no settled capture
matched 1166/1167; no planned fullname collided. Seven immutable pages were
created once on `sandbox-for-codex` under `muse-p-colon-*` and never edited.
Every read-back source was byte-identical and every capture was stable across
two independent anonymous GETs. Seven of the eight ordinary probe-page cycles
were used; production was never accessed. Body HTML, visible text and footer
text nodes are in the lane's `capture-analysis.jsonl`.

| probe | live body | visible text | footer text node | snapshot-93 reference |
|---|---|---|---|---|
| 1166-min `: [[code]][[/code]]\n[[footnote]][[/footnote]]` | footer only | (empty) | `1.` + `.` | identical |
| 1166-ctrl close on own line | footer only | (empty) | `1.` + `.` | identical |
| 1167-min `: [!-- --]\n[[footnote]][[/footnote]]` | `<p>:<sup class="footnoteref">…1…</sup></p>` + footer | `: 1` | `1.` + `.` | identical |
| 1167-stage `: [[footnote]][[/footnote]]` | `<p>:<sup…>1</sup></p>` + footer | `: 1` | `1.` + `.` | identical |
| 1167-nospace `:[!-- --]\n[[footnote]][[/footnote]]` | `<p>:<sup…>1</sup></p>` + footer | `: 1` | `1.` + `.` | identical |
| shared plain `: t\n[[footnote]][[/footnote]]` | footer only | (empty) | `1.` + `.` | identical |
| shared footnote alone | `<p><sup…>1</sup></p>` + footer | `1` | `1.` + `.` | identical |

All seven are byte-exact under the binding symmetric metric: live bytes
canonicalized directly; reference output canonicalized after exactly one
purifyHtml/libtidy-equivalent pass, never tidied twice.

## Mechanism actually established

The probes do **not** support the triage's pass-order account (comment elision
before versus after the space-before-footnote join). The decisive fact is the
**space-before-footnote join itself**, and what is left after the join:

- The reference's Footnote rule matches `/\s*\[\[footnote\]\]…/` and consumes the
  whole whitespace run directly before the opener. For `: [!-- --]\n[[footnote]]`
  the comment elision removes the only non-whitespace token on the colon line,
  leaving `: ` + LF + opener as one contiguous run; the footnote match consumes
  the space as well as the LF, producing a bare `:` line. The Deflist rule
  requires a `: ` term prefix, so a bare `:` line is not swallowed and Paragraph
  keeps the visible colon plus the inline reference digit.
- For `: [[code]][[/code]]\n[[footnote]]`, the empty inline code stays literal in
  the fossil source, so non-whitespace separates the colon-space from the LF.
  Only the LF is consumed, leaving `: [[code]][[/code]]<fn>` — a `: ` line that
  Deflist swallows together with the footnote, giving footer-only.
- For `: t\n[[footnote]]`, the same non-whitespace separation leaves `: t<fn>`,
  also swallowed by Deflist, giving footer-only with a bare `1.` footer body.

The 1166 discriminating control (closer on its own line) is also footer-only on
live, so the `[[/code]]` line-ending exception is not the discriminator; FTML's
`wikidot_line_end_required_closer` account does not describe live here. The
1167 stage-order and no-space controls both keep the visible colon and body
digit on live, so neither comment-elision ordering nor the absence of the
colon-space changes the polarity. The reference's behavior follows the live
evidence in every case.

## 1164 stale-snapshot provenance

Source `a\n: \nb`, SHA-256
`41a5f371961bc06c1f76d8c866d0282c280fc16eac709517cc41f13b28804cb8`. The settled
capture `definition-list/swallowed-term-line-paragraph-split` (page
`muse-probe31-deflist`, 2026-11-26) records live as text `a` at top level, a
`<br>`, then `<p>b</p>`, with the `: ` line invisible and no dl/dt/dd. That
capture is element-inspection only, so no raw-byte canonical comparison can be
formed for it. Fresh snapshot-93 rendering gives exactly `a<br />\n<p>b</p>`
(byte-pinned here); the older snapshot-59 reading `<p>a<br />\nb</p>` is stale.
Nothing was changed for 1164.

## Pins

`cases.jsonl` holds the byte-exact sources, `expected.json` the exact reference
renders, `captures.json` the settled 1164 structure capture plus the seven raw
live captures with hashes and validity flags, and `verify_refcorr73.py` checks
render bytes, source/HTML hashes, capture validity, the 1164 structure oracle,
the stale-snapshot distinction, and seven one-purify live-fidelity comparisons.
