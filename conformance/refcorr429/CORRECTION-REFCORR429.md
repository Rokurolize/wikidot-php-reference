# REFCORR429: an `[[html]]` block between an inline marker and its closer

No parser or renderer code changes. No capture had shown what live prints when an inline marker opens before an `[[html]]` block and closes after it. The block ends the paragraph, and a marker cannot pair across that break, so live prints both `**` as text in separate paragraphs. The reference already did this.

- `closed-marker` is the plain case, `**` with text on both sides.
- `variants` has `__` and `^^` alone on their lines, two blocks between one pair, and `{{` with blank lines around the block. All of them stay text. `[[span]]` is different: it is closed and opened again, and the text after the block ends up in the `<iframe>`. An `[[html]]` that does not start a line is text, so there `//` does pair.

FTML keeps one paragraph with `<strong>` in `test/html/format-scope-leading-break` and `test/html/format-scope-two-html-blocks`, which disagrees with live.

The cases are the pages `wpr-bh-b4-html1` (page 1470413659, revision 1549294693, 2026-12-28T20:06:40Z) and `wpr-bh-b4-html2` (page 1470413660, revision 1549294700, 2026-12-28T20:07:20Z), saved for this round with account A.
