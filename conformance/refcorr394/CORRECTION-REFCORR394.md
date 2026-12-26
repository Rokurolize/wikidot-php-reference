# REFCORR394: text after an uppercase explicit list

Live reads `[[OL]]` and `[[UL]]` as list openers, but no closer ends them, so text after the closer joins the last item. Two details of that were wrong:

| Source | Live | Reference before |
| --- | --- | --- |
| `[[OL]]\n[[li]]a[[/li]]\n[[/ol]]\nb` | `<ul>\n<li>ab</li>\n</ul>` | `<ul>\n<li>a<br />\nb` |
| `+ [[OL ID="i"]]\n[[li]]b[[/li]]\n[[/ol]]\nz` | `<h1 id="toc0"></h1>\n<ul>\n<li>bz` | `<h1 id="toc0"></h1>\n<ul>\n<li>b<br />\nz</li>\n</ul>` |

- **The break.** The closer owns one line break. Text on the next line joins the item directly, and only a blank line leaves a `<br />`. The reference handled this only when `[[/li]]` and `[[/ol]]` were on the same line.
- **The closing tags.** They come from the `</p>` that ends the paragraph run the list and the text share; Tidy turns it into `</li></ul>`. A run that starts with a heading is not wrapped, so the list stays open there. The reference decided this by whether a line break followed the opener, which got both rows of the table wrong.

`refcorr85` pinned an uppercase list followed by a blank line and text as unclosed. That pin was cut out of a shared batch page, and standalone saved pages of the same shape close the list, so it is superseded. Two later verifiers copied the pin and are updated.

The regression case is saved page `wpr-bh-mq261226-45` (page 1470397429, revision 1549245132, 2026-12-26T04:03:54Z). The verifier renders it under that page name and compares it with the captured HTML. No live access was used in this round.
