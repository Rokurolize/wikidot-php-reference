# REFCORR351 — Keep authored empty inline elements through Stage 1

## Saved-page evidence

The authenticated saved pages and ViewSource responses in this round come from sandbox-for-codex. All sources were checked by page ID. Waves b through k reuse existing captures. Waves l through q tested adjacent cases with a five-second minimum pause after each save. The verifier checks the source digests and exact saved HTML, including whitespace and token numbers.

Two empty elements with a space between them can leave a paragraph inside a bare or attributed div (i01, i02), an empty heading span (k06), or a space in an enclosing inline element (k01, k03). A single element, adjacent elements, whitespace inside one wrapper, and whitespace between two wrappers have distinct outcomes. A heading containing one empty span still loses both spans after Tidy. The table, list, quote, note, comment, nested wrapper and module cases exercise these distinctions away from the paragraph root.

## Allocation and repair

The email label in m01 and m03 exposes the reversed decimal Mathinline placeholder, as in REFCORR258. Both show 7, the same as whitespace-only m02 and m04. Empty Raw in m05 shows 6. Two nested spans in p01 show 9. The heading probes o01 through o03 and the nested n05 and n06 probes rule out adding an emphasis pair or collapsing a whole subtree into a new atom. A standalone inline formula in wave l does not expose a token number.

Allocate the existing paired empty placeholders for authored Span and Size even when their body has zero bytes. Empty Raw keeps one token and emits its normal pre-wrap span. Synthetic layout placeholders remain invisible. Tighten can now keep the generated markup and the intervening space for the unconditional libtidy.so.58 pass. This removes the paragraph-specific exception and the extra heading tokens. No Stage 2 settings, sentinel handling or Tier 4 zones changed.

## Historical checks

The old REFCORR84 and REFCORR341 bare-div expectations and the REFCORR84 nested Raw expectation are superseded by i01, i02 and k01. Their frozen files remain unchanged. The L1e and REFCORR98 raw assertions and REFCORR84 nested token assertion now pin the intermediate elements, with the same final HTML checks.

REFCORR126, 192, 216 and 221 combined historical parsers with the current renderers, allowing the newer Stage 1 behavior into the predecessor output. Each now extracts its complete predecessor commit into a temporary directory and checks every supplied before-copy byte for byte before running all 81 historical inputs. REFCORR141 passes without a verifier change.

The original 11,455 corpus and conformance inputs have 62 token-table changes and 164 raw HTML changes. Only the three superseded records change final HTML, representing two distinct source strings. All 7,071 corpus renders are unchanged. Four live-prover inputs also change. Saved pages i01 and q01 cover the bare div, native list and space- or tab-separated definition terms.
