# REFCORR355 — Reject an invalid table tail before allocating cells and rows

## Evidence

A list ending in a definition inside a cell exposed a second problem. Once the table failed, the page showed literal markup as expected, but a later inline math marker in an email label had advanced by exactly four IDs for one cell and six for two. The reversed digits between replacement characters in the saved label expose the allocated ID. Bare tables isolate the same difference without lists, quotes or definitions. Each page was saved separately and its exact input checked with ViewSource by numeric page ID.

The newline-delimited one-row cases bt04 and bt13 leave the label at 9 with either one or two cells. With two rows of two cells bt15 still shows 9. Before this round the IDs were 13, 15 and 21. Removing both newlines in bt28 gives 5. Extending the compact case to two rows of three cells in bv02 still gives 5, where the previous reference gave 21. The differences count precisely one opening and closing token per rejected row and per rejected cell. They arise in Stage 1, before Tidy sees any HTML.

## Mechanism and limits

Validate the residual after the last accepted row as part of matching the outer table. The parser previously emitted each complete cell and row and then rejected the remaining tail, leaving unused token IDs. The existing grammar for trailing scored rows, fostered text, crossed closers and nested residuals now returns the suffix or rejects the match before row emission. The accepted path appends the suffix in its original position. No token renumbering or extra Stage 2 repair is needed.

The 11,757 pre-existing inputs retain their exact expansion, raw HTML and final HTML. In 42 token tables the removed allocations total 58 row pairs and 58 cell pairs. Controls distinguish invalid row heads and bodies, stripped comments, accepted scored tails, header cells, multiple rows, inter-row text and a preceding valid table. Pairing a rejected closer with a later valid row is a separate outer match question.

Run python3 conformance/refcorr355/verify_refcorr355.py to check both frozen copies of the saved HTML against current rendering.
