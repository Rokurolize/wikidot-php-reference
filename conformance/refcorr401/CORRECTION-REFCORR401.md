In `> [[OL_]]t3`, blank line, `t5`, live prints `<blockquote>t3</blockquote>`; the reference printed `<blockquote><p>t3</p></blockquote>`.

A scored uppercase opener eats the line breaks in front of it. The reference did this after a list, a bibliography and a table row, but not after the start of a quotation. The quotation's own lead break therefore survived, split the start tag from `t3`, and left `t3` as a paragraph of its own.

The regression case is saved page `wpr-bh-mq261226-32` (page 1470397411, revision 1549245028, 2026-12-26T03:56:01Z). The verifier renders it under that page name and compares it with the captured HTML. No live access was used in this round.
