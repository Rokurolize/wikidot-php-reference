An uppercase `[[UL]]` holds an item with a blank line inside a span. Live prints the span with its two line breaks and numbers the email token below it 24; the reference dropped the span and printed 20.

The email number was right as such: it is the token's index, and four tokens were missing before it.

- Two are a paragraph. The part of the item before the blank line is a paragraph run of its own. Paragraph wraps such a run if it holds an explicit list, which the parser marks on the list's own tokens. An uppercase list prints no list tokens, so the mark was lost. Its items now carry it. The restored paragraph is also what makes Tidy keep the span and its breaks.
- Two are the start and the end of the uppercase list. Live numbers them although neither prints anything. The parser now does the same.

The regression case is saved page `wpr-bh-mq261226-192` (page 1470398643, revision 1549248900, 2026-12-26T09:02:07Z). The verifier renders it under that page name and compares it with the captured HTML. No live access was used in this round.
