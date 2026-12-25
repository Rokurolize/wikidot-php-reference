# REFCORR386 — A scored `[[a_]]` closer discards the indentation of the next line

The authenticated sandbox save `wpr-bh-261225-span01` (page 1470395763, revision 1549239037, 2026-12-25T15:50:57Z) proved that live drops the horizontal indentation that follows the line break after a scored anchor, exactly as it does after a scored `[[span_]]`. The offline renderer consumed only the line breaks after the scored closer (`Anchorlink.php`, single-anchor trail) and kept the indentation, which left a stray space inside the paragraph and a stray `<br />` in front of a following `[[div]]`.

| Input (source) | Live (saved page) | Reference before the fix |
| --- | --- | --- |
| `B1pre\n[[a_ href="#b1"]]B1x[[/a]]\n  B1post` | `<p>B1pre<a href="#b1">B1x</a>B1post</p>` | `<p>B1pre<a href="#b1">B1x</a> B1post</p>` |
| `B3pre \n[[a_ href="#b3"]]B3x[[/a]]\n B3post` | `<p>B3pre <a href="#b3">B3x</a>B3post</p>` | `<p>B3pre <a href="#b3">B3x</a> B3post</p>` |
| `B4pre\n[[a_ href="#b4"]]B4x[[/a]]\n  [[div]]\nB4d\n[[/div]]` | `B4pre<a href="#b4">B4x</a>\n<div>\n<p>B4d</p>\n</div>` | `B4pre<a href="#b4">B4x</a><br />\n<div>\n<p>B4d</p>\n</div>` |

The whitespace-only line after the closer in B2 (`B2pre\n[[a_ href="#b2"]]B2x[[/a]]\n \nB2post`) is not indentation and renders the same on both sides (`<p>B2pre<a href="#b2">B2x</a>B2post</p>`).

The fix removes the indentation from the trail probe of the single-anchor path and reconciles the consumed length with the source. When a block directive follows, the line break is kept and only the indentation is dropped. The nested and split-anchor path of the same rule is untouched.

Pages `wpr-bh-261225-span02`, `wpr-bh-261225-span03` and `wpr-bh-261225-span04` are live controls for the Span rule (tag grammar, image and late-rule constructs, mixed nesting and block contexts). All 111 span blocks on the four pages render on live as the reference renders them (page 3 after the token normalisation described below), before and after the fix. `Span.php` is unmodified by this round.

The six `variation` cases carry minimal inputs whose expected output is the captured in-page fragment of page 1 between its `<hr />` separators. Each was also rendered standalone and equals that fragment. Cases v4, v5 and v6 are the unchanged controls (whitespace-only line, `[[span_]]` followed by text, `[[span_]]` followed by an indented `[[div]]`).

Provenance notes: page 1 was submitted with six tabs. ViewSourceModule displays a line-leading tab as four spaces, so the submitted text does not read back byte-identical. `source` is the ViewSource read-back text and `submitted_source` is kept beside it; both render to the captured HTML. Page 3 carries a `[[html]]` block whose iframe `src` ends in a page-dependent token (live `-1729774043669770633`, harness stub `-926650517174250593`). The verifier normalises only that token for page 3 and `expected.json` holds the harness form.

The verifier checks the source digests, the page ids, the revision ids and timestamps, exact `harness/batch.php render` agreement with `expected.json` for all ten cases and with the captured HTML for the four captured pages (page 3 after the token normalisation).
