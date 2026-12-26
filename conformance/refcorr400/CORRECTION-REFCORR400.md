In `* [[[ol]]`, `loose`, ` [[/ol]]`, live prints `loose` without a break before the list closes; the reference printed `loose<br />`.

Outside an item the list closer absorbs the line breaks before it. The reference removed them only when they touched the closer, so one space of indentation in front of `[[/ol]]` kept the break. The closer now absorbs that indentation too.

The regression case is saved page `wpr-bh-mq261226-05` (page 1470397258, revision 1549244400, 2026-12-26T02:57:50Z). The verifier renders it under that page name and compares it with the captured HTML. No live access was used in this round.
