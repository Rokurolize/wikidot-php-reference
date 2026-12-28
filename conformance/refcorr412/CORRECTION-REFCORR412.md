# REFCORR412: parser functions, quotes, tables, tabs, notes and code are plain rules again

Like REFCORR410 and 411, this removes code that imitated what Tidy already does. The three captures were taken from saved pages on `sandbox-for-codex` on 2026-12-28; `captures.json` has the full provenance.

**`parser-functions`.** `#if` compares its condition as written with the empty string, `0`, `null` and `false`, so `[[#if  0  | T | F]]` with a second space prints `T`. The reference trimmed the spaces and printed `F`. That trim was the only reason for keeping tabs apart until `#if` ran: a tab becomes four spaces like anywhere else, and `\t0\t` is true because of them. The page also shows the order. `#if` runs before `[[iftags]]`, as in REFCORR113, and before comments, as in REFCORR89. The rule `Expr` now holds all three functions and stands in that place; `Ifexpr` did nothing and is gone.

**`quote-indentation`.** The original rule indents a nested `<blockquote>` by four spaces for each level. Tidy drops them, except in front of a quote that an open link crosses: `b <a href="/y"></a>`. The reference had removed the indentation and put back a line break in front of the closing tag only.

**`tab-titles-and-image-align`** is a control for the shorter `Tabview` and for `[[F>image]]`, which gets no alignment class.

What does the rest:

- **Tables.** Leaving out the original's indentation and blank lines changes none of 30,000 generated pages with links, spans and lists that cross cells, so the short form stays.
- **Notes and bibliography.** Tidy removes control characters and the space in front of a closing `</div>`. The checks for an empty note, and the separate line-break token of the bibliography, are not needed.
- **Code.** Tidy removes an empty `<pre>` and empty `<span>`s, prints the line breaks around `<pre>`, and turns a non-breaking space into a space.

The verifiers of REFCORR89, 91 and 92 used to put a few old files into the current tree. They now replay the whole snapshot those files come from, which gives the recorded result for every case.
