Three saved pages put a break or a space next to an anchor delimiter, and the reference kept or moved bytes that live drops or leaves in place:

| Source | Live | Reference before |
| --- | --- | --- |
| `[[A_]]** [[/a]]y` | `<a>**</a>y` | `<a>**</a> y` |
| a scored closer followed by an indented line | the indentation goes with the break | indentation kept |
| `> [[A]]`, blank quote line, `[[ul]]`, `[[/ul]]`, `[[/a]]` | two paragraphs, the anchor reopened in the second | one paragraph with `<br />` |

- Only a plain anchor moves the blanks before its closer to the outside. A scored one eats the break and the blanks after it.
- The explicit list parser matched "quote start, anchor start" before a list with `$`, which also matches before a trailing newline, so it cut the source across a blank line. It now uses `\z`.
- An explicit list inside a quotation takes part in Paragraph the same way as one outside. The exception for quotations is gone.

`refcorr119` recorded the third shape as a known difference from its frozen live page; its two pins and the harness-derived `variation-scored-anchor` pin of `refcorr-next` are superseded.

The regression case is saved page `wpr-bh-mq261226-09` (page 1470397268, revision 1549244435, 2026-12-26T03:00:15Z). The verifier renders it under that page name and compares it with the captured HTML. No live access was used in this round.
