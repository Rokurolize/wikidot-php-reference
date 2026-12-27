# REFCORR409: Paragraph and Anchorlink are one simple rule each

A paragraph is a line followed by a blank line, and it is wrapped in `<p>` unless it contains a block. An anchor link is an opener and the next closer. Tidy does the rest. The passes that used to surround these two rules imitated what follows from them, and on two shapes they were wrong. Both were captured from saved pages on `sandbox-for-codex`; `captures.json` has the full provenance.

**Nested empty links** (`wpr-bh-arch1124-p1`, page 1470405172, revision 1549266008, 2026-12-27T04:59:04Z):

    [[a]]
    [[a]]
    [[/a]]
    [[/a]]

Live keeps the line breaks: `<p><a href=""><br /></a> <a href=""><br /></a><br /></p>`. The reference collapsed the openers and dropped the breaks. That came from REFCORR74 case `971`, whose capture recorded only that two empty links are shown; its expected HTML was output of this parser. The capture here supersedes it.

**`[[html]]` before a definition list** (`wpr-bh-arch1124-p2`, page 1470405173, revision 1549266017, 2026-12-27T04:59:40Z):

    [[html]]
    x
    [[/html]]
    : a : b

Live leaves the iframe bare, followed by `<br />` and the list. The reference wrapped the iframe in `<p>`. The number at the end of the iframe URL is new on each render and is ignored in the comparison.

**REFCORR-NEXT.** For `[[a]]** [[/a]]y` the parser used to move the space out of the link. Now Tidy does it. The final HTML is unchanged and still equals that round's live capture, but its verifier also pinned the Stage 1 HTML. The four cases concerned have an override with `expected_render_raw`, the new Stage 1 HTML. The two captures here do not contain this shape: the override follows from the parser change and from REFCORR-NEXT's own capture.
