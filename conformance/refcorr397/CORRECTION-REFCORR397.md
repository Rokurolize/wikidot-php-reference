Paragraph decides which runs stay without `<p>`. Four of those decisions were wrong at the edge of a block:

| Source | Live | Reference before |
| --- | --- | --- |
| `[[footnote]]..[[/footnote]] [[div]]` | bare reference | `<p>` around it |
| `text`, `[[a_ href="#f"]]x[[/a]]`, `[[f<image ..]]` | `<p>text<a>x</a></p>` | bare |
| `text`, a `[[ul_]]` list, blank line, `||b||` | `<p>text</p>` | bare |
| `[[DIV]]`, `[[SPAN]]`, `[[UL]][[LI]]A..` | `<p><span><br /></span></p>` | bare |

- A footnote reference counts as the text that leads into a block, whichever block it is. The reference allowed this only before the footnote footer.
- An aligned image ends the paragraph before it, so the scored anchor there no longer decides the wrapper.
- Text after a scored list's closer belongs to the same run, so the run is wrapped even when the list closed at the page root.
- An uppercase `[[UL]]` opens no list, so its item is not a block that keeps the break before it bare.

The verifiers of refcorr204 and refcorr206 replayed their predecessor from today's tree plus one frozen file. They now use `replay_predecessor.py` with the original parent commits; their recorded bytes are unchanged.

The regression case is saved page `wpr-bh-mq261226-185` (page 1470398635, revision 1549248865, 2026-12-26T08:57:52Z). The verifier renders it under that page name and compares it with the captured HTML. No live access was used in this round.
