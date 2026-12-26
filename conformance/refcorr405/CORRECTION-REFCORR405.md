In `+ [[f>image x.png class="[[x]]"]]`, live keeps the text behind the image, `"]]`, inside the heading; the reference printed it as a paragraph of its own and then opened another for the next line.

A floated image puts blank lines around itself, so the rest of the heading line becomes a separate paragraph run that ends with the heading's closing token. Paragraph wrapped it. Live leaves a run bare when it holds a block's closing token. The reference already did that for quotations, native list items and table cells, and for a heading only if a collapsible crossed it. That condition is gone.

The regression case is saved page `wpr-bh-mq261226-200` (page 1470398655, revision 1549248956, 2026-12-26T09:06:59Z). The verifier renders it under that page name and compares it with the captured HTML. No live access was used in this round.
