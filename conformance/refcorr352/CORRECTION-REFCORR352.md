# REFCORR352 — Keep explicit list boundaries visible to later rules

## Evidence

Each case is a standalone saved page on sandbox-for-codex. Authenticated ViewSource matched the submitted bytes. The comparison uses the saved page content without preview or HTML normalization. In the focused series of 309 source-verified pages, 210 differed on the predecessor. The new renderer agrees with all 309. This round pins a subset including all 14 original mismatches in b and d. d13 and d14 are unchanged controls. Four other submissions with trailing whitespace failed the source check and are excluded from both counts and pins.

## Line boundaries and paragraph allocation

Prefilter adds two terminal line feeds. In ordinary flow a plain closer consumes one and a scored closer consumes both. Deflist requires a real terminating LF. In d04 the last definition stays literal. In d06 following text supplies a terminator. In d17 the blank line is internal. In d18 another definition follows the blank line. In d11, d12 and d15 an outer plain closer supplies the last LF. Deflist consumes it before Newline can emit a break. d13 keeps its break.

The plain item body must retain the actual LF runs. aa03 and aa04 differ at the item close, where an authored LF can produce a break on a continuation. Container and table framing still apply, but an incomplete table row is ordinary input to later rules. Compare ae01 and af01 with the aligned rows in ac04 and the table followed by another paragraph in af03.

A paragraph run may include explicit list delimiters. An interior blank line can terminate a paragraph starting before the list. At EOF the last unterminated run has no wrapper. Tidy discards many invalid outer paragraphs. To distinguish equal-looking results, q03, r19, t01, t03, t08, u21 and z13–z14 place inline math in an email label. The reversed decimal placeholder in the saved span records the math token number. For example, q03 exposes token 16 after two items. REFCORR86 and 87 now check the authored item and paragraph tokens independently of repaired HTML.

## Stage 1 and Tidy

Loose initial text enters Stage 2 without a synthetic item pair. In r17 and s09 Tidy can place the next item in a list inside the dd. An early closing li ended the dd prematurely. As in a native list, the actual list end closes the last item. When the explicit opener sits in a native list, that native list can end first. A later ordered-list close alone leaves a break inside the preceding item. Closing the item first produces the separate markerless item visible in ac14 and ae16. The crossed note variants ae05 and ae06 expose the same boundary without a native list. The blank line after the native list also separates loose paragraph text in ae11. The repair pipeline is unchanged.

## Historical contexts

Authenticated ViewSource confirmed that REFCORR94 used a div on page 1470227051, including the case named `case-inline-ul-prose-eof`. REFCORR108 used case divs on 1470241324. The two REFCORR123 bodies were followed by W34 marker text on 1470264020. ab04, ab05, ab08, ab09 and ab10 reproduce these boundaries and preserve the old fragment bytes. ab03, z03, w01, v01 and z04 test the corresponding standalone forms. In REFCORR149 the cited page 1470266946 contained only the scored ul witness. ae05 and ae06 check the ordered and unscored variants independently. The supersession ledger records the individual changes, including REFCORR342 controls with no independently verified saved source. All historical capture and render files stay frozen.

The before-render checks in REFCORR87, 125, 131, 144 and 154 replay the original PHP trees and verify the frozen file copies against them. This keeps the 79 recorded predecessor cases independent of later changes to list, paragraph and inline parsing.

## Verification

Run `python3 conformance/refcorr352/verify_refcorr352.py` to check the hashes, saved-source flags and final bytes against both frozen records.

### External bank replay

On base `54148ac`, the external tier 3 gate checked 7,025 live records. It reported five improvements and one regression. Its copy of REFCORR94 honors the supersession ledger. A second copy named `ftml-c-live-batch-results::inline-ul-prose-eof` comes from the external archive and is marked `wrapped_in_case_div=true`. Both have revision 1548860573, the same URL, identical source and identical original HTML. The gate evaluated the extracted fragment at bare EOF. Lines 53–55 of the authenticated ViewSource on page 1470227051 give the complete wrapper reproduced independently in ab10. Its saved HTML is exactly the original fragment enclosed by that div.

For this external bank, run `python3 conformance/refcorr352/replay_wrapped_bank.py /home/roku/src/Rokurolize/orchestrator/tools/php-ref-refactor-gate.py --base-ref 54148ac` after the ordinary gate. It checks the revision, URL, wrapping flag, source and original HTML, checks the complete pair against ab10, and passes the full bank to the external Gate 2 implementation without a cache. The contextual replay kept all 7,025 records, including the separate bare case, and produced five improvements, zero regressions and zero errors. No external files or historical records were changed. The optional replay requires the original external archive and will reject a missing or different duplicate.

The full 7,071-input corpus comparison changed 20 final outputs. Input numbers 526, 1801, 2161, 5519, 6048, 6314 and 6468 are pinned directly in ae01, ae16, af01, y01, af02, y02 and y03. The remaining changes cover native, heading and quotation prefixes, plain leading text, an inner div and item line breaks. See x01–x05, x07, x10, x13–x14, z03–z04 and the EOF controls above. There were no new errors or warnings.
