An uppercase `[[UL]]` or `[[OL]]` opens no list on live; only its items and the break after its closer show. Two cases of that were missing:

| Source | Live | Reference before |
| --- | --- | --- |
| `[[UL]][[/ul]]` | `<br />` | nothing |
| `* [[Ol]]`, blank line, `[[/ul]]` | `<br />` | nothing |
| `> [[OL]]`, `[[li]]a[[/li]]`, `[[/ol]]` | `<li>a<br />` | the break in an extra unstyled item |

- With no content before the closer, the closer's line break stood in a run of blanks and was dropped. It is now a break of its own.
- When a quotation ends between the opener and the first item, a lowercase list wraps that end in an unstyled item and closes its items in the open. An uppercase opener has no list to protect, so it no longer does.

The regression case is saved page `wpr-bh-mq261226-41` (page 1470397424, revision 1549245104, 2026-12-26T04:01:29Z). The verifier renders it under that page name and compares it with the captured HTML. No live access was used in this round.
