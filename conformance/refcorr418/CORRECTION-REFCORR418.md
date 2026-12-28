# REFCORR418: `[[html]]` with a single `<iframe>` prints it

Live stores the body of an `[[html]]` block as a page of its own and embeds that page in an `<iframe class="html-block-iframe">`. If the body is nothing but one plain `<iframe>`, live prints that `<iframe>` itself.

Plain means that the element is empty and every attribute has a quoted value, no value, or a number without quotes. The condition comes from the local corpus of live pages, which has the rendered HTML beside each source. Of its `[[html]]` blocks that start with `<iframe`, 689 can be found again in the HTML, and all 689 agree:

| | `<iframe>` printed | body stored |
| --- | ---: | ---: |
| matches the pattern | 623 | 0 |
| does not match | 0 | 66 |

Of the 623, 622 also render the same bytes here. In the other one, on `game-over-xylynn-qwrvyn` of the Chinese wiki, live has a `<br />` within the `<iframe>` that nothing in the source explains.

The 66 include text or a link within the `<iframe>`, two of them in one block, a space before `>` or after `=`, and unquoted values such as `100%`. 57 more blocks could not be found, because their page has changed or hides them.

`[[embed]]` has a similar pattern in `conf/wikiparser/embed/default.php` that does not take unquoted numbers. No page in the corpus shows how live treats those in `[[embed]]`, so that pattern is unchanged. Event handlers and `javascript:` addresses in an `[[html]]` `<iframe>` are not covered by any page either; they follow the same rule.

The regression case is saved page `wpr-bh-mq2-249` (page 1470401495, revision 1549259054, 2026-12-26T22:56:52Z). No live access was used in this round.
