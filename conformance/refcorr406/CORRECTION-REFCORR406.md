In `: term1 [[size 90%]] : ` with the closing `[[/size]]` on the next line, live makes a definition with the term `term1` and an empty value; the reference dropped the line.

A definition needs a blank on both sides of its second colon. The colon here ends its line inside the size span, and Size trims blanks at the end of every line in its body, so the separator was gone before Deflist ran. Size now keeps the blanks after a colon that ends a line. If the line turns out to be ordinary text, they are trimmed before the line break as before.

The regression case is saved page `wpr-bh-mq261226-203` (page 1470398661, revision 1549248972, 2026-12-26T09:08:48Z). The verifier renders it under that page name and compares it with the captured HTML. No live access was used in this round.
