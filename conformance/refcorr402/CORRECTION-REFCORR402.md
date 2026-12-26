In `[[ul]][[OL]][[li]]||a||b||`, blank line, `c[[/ul]][[/li]]`, preceded by two more lists of the same shape, live lets the `[[li]]` of one list pair with the `[[/li]]` that sits in another. The rest of the page becomes part of that item, and the nested lists are rewritten around it. The reference paired items within their own list only, so the item tags stayed literal and the last table landed outside the list.

Three causes of misplaced containers, found from the group's three captured pages:

- Live rewrites the outermost list first and pairs the item tags in its body without looking at the lists nested inside. An item can therefore open in one list and close in another. The parser now finds such items first and pairs them the same way.
- Scored uppercase lists went through an older rebuild path that moved table and definition-list tokens in the item. That path is gone; a scored uppercase opener now simply eats the line breaks before it, and a second item in a table cell keeps its split lead.
- A `[[div]]` opener whose attribute tail swallows a closer is accepted by counting what is left for the enclosing divs. The count now follows the atomic recursion of the live regex, so the opener takes its nested pairs and its own closer first.

The regression case is saved page `wpr-bh-mq261226-260` (page 1470398953, revision 1549250560, 2026-12-26T11:06:58Z). The verifier renders it under that page name and compares it with the captured HTML. No live access was used in this round.
