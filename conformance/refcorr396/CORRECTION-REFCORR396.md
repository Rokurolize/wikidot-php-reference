A line of blanks before a paragraph `�999�` changes what live prints:

| Source | Live | Reference before |
| --- | --- | --- |
| `@@c  d@@\n\n�999�` (refcorr126) | `<p>9995</p>` | `<p>9995</p>` |
| `@@c  d@@\n  \n�999�` | `<p>999</p>` | `<p>9995</p>` |

In the first row the second U+FFFD pairs with the opening delimiter of the paragraph's end token, and that token's index 5 becomes visible. In the second row the pair closes and the end token renders. Prefilter erases the blanks, so both sources used to reach recovery as the same text.

**What is not known.** The captures give the two results but not why live tells the sources apart. The change is therefore as narrow as the evidence: digits that name no token, between two U+FFFD that fill a line, directly after a line of spaces or tabs. Prefilter marks the numbers that qualify inside the text itself, and recovery closes the pair for those only. Nothing else in the Tier 4 recovery code changes.

The regression case is saved page `wpr-bh-mq261226-63` (page 1470397542, revision 1549245668, 2026-12-26T04:56:38Z). The verifier renders it under that page name and compares it with the captured HTML. No live access was used in this round.
