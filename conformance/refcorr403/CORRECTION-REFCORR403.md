In `[[UL]]**a[[/ul]]` followed by `* b**`, live keeps both `**` literal and prints `**a` as a paragraph; the reference made one bold run across the list boundary.

Bold cannot cross a line break, so the question is which breaks are left between the two lists:

- The closer of an unscored uppercase list eats exactly one line break (REFCORR394). A `* ` list brings two of its own, and the parser reduced the rest to one. Two now remain, which ends the paragraph and stops the bold run.
- A scored closer eats the breaks directly behind it. If spaces come first, as in `[[/ul]]  `, it eats nothing. The parser ate through the spaces.
- A scored `[[ul_]]` in a table cell eats the break before it, as it does everywhere else. The parser left a barrier there, so a bold run that live keeps was lost.

The regression case is saved page `wpr-bh-mq261226-124` (page 1470398054, revision 1549247215, 2026-12-26T06:57:15Z). The verifier renders it under that page name and compares it with the captured HTML. No live access was used in this round.
