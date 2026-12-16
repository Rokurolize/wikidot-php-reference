# REFCORR364 — Let list items cross block boundaries without synthesizing list markup

## Saved evidence

The four groups dh, dn, do and dp contain 106 independent saved pages. The predecessor at 7bfee51 disagrees with 86. All 106 match after this correction, including 105 probes that expose the token index through an inline equation in an email label. The saved page reverses the placeholder along with the label, so the digits in that label must be read backwards. The complete HTML is compared without rewriting those digits. The focused cases here include independent controls for balanced blocks, headings, inline wrappers and literal closers.

In dh22 the unrecognized inner div opener leaves the first closing tag paired with the outer div. Its end token is inside the item. The second closing tag is literal text after the list. The live marker is 13. Inventing a new list for the closer and balancing the item locally moves that marker to 19. A second real item (dn13), a preceding bracket table (dh02) and alternate enclosing blocks exercise the same boundary. The live marker in dp26 moves from the predecessor's 24 to 16 when a bracket table occupies a separate paragraph. The existing Tableadv rule already supplies its own boundaries.

## Mechanism

Preserve the item text and its line feeds for Newline and Paragraph. A container end in an item does not justify emitting an extra item close, opening a second list, relocating a subsequent literal closer or forcing a break. Only the existing blockquote tail needs the unmatched blockquote flag. Keep the pipe table row handling distinct from bracket tables. The raw HTML can cross tag boundaries. Both Tidy passes run as usual.

In a split pair of ordinary nested anchors, the two line feeds on either side of the consumed outer closing tag are distinct. The anchor rule must preserve that separation even when the next line starts with a closing tag. The do cases vary the following tag and whether it is consumed. dn01 requires both parts of this change. The first anchor contains two breaks, the paragraph after the heading ends in two breaks, and the unmatched closing tag follows the list without a break.

## External bank

The bank also replays issue2240-full without its enclosing div. An authenticated reread of [the full source](https://sandbox-for-codex.wikidot.com/ftml-refill12-tables-20261208-035008-6861f266) (page 1470234867, archived revision 1548873593) confirms that wrapper. Both revisions of the parser match the full 3,484-character page. dr01 saves the extracted example alone and confirms the single trailing break before its literal div closer. dr02 and dr04 vary the alignment and its body. dr05 and dr06 vary the enclosing div and its closing tag.

The separate dr03 probe removes the alignment entirely. Both versions leave the final literal closer outside a paragraph after the resulting pipe table. Its saved page wraps the closer in a paragraph. That table boundary needs a separate investigation.

## Historical evidence

The REFCORR85 capture for 1900-list-heading-anchor-cross contains a fragment ending at the heading. An authenticated reread of [the original page](https://sandbox-for-codex.wikidot.com/probe-audit-20261207-s6) (page 1470223899) confirmed the archived source at offset 6341. The complete section between the S6CASE_1900_03_li_heading_flat_div_anchor markers agrees with the corrected renderer in context, including toc12. This is a section comparison. Other sections include unrelated module dispatch and uppercase markup.

dn01 saves the same input alone with the trailing LF removed by save normalization. dn02 adds the independent token marker and confirms index 24. The override ledger updates the current expectation in REFCORR85 and its copy in REFCORR158. All historical files remain intact. REFCORR158 replays its 16 before-render cases against the mutually compatible parent of ed9a4b1 and checks both original after records separately.
