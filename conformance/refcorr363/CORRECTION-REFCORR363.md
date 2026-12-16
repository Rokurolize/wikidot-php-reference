# REFCORR363 — Preserve the paragraph boundaries of scoped and nested list items

## What the saved pages distinguish

The same list item has the same line feeds inside a span, a div, a note or a collapsible. Preformatting the item in List lost the original blank lines before Deflist, Newline, Paragraph and the inline rules could inspect them. The difference is visible even when Tidy discards a paragraph. In the marker cases a math token inside an email label exposes its index in reverse decimal order. An extra paragraph adds two to this index.

Keep the item text and both list boundaries in the paragraph run, including at nested list depth. A scored opener consumes preceding whitespace. A scored closer can join a final item run to the enclosing block end, which keeps that run bare. In dh01 this gives `<li>ab</li>`. A plain list in the same position can leave the final paragraph around b. The upper-case, tab and crossed-container cases with separate framing retain that path.

A native sublist leaves a paragraph boundary in the enclosing item. di04 and di05 show why that matters for Strong. With ordinary text the delimiters pair. With the native list the delimiters remain literal. The same boundary stops Emphasis, Underline and Strikethrough. dk01 preserves both breaks around a blockquote in a span. A single line feed between a block end and an item close is visible, including after a note or a collapsible in a nested list. Newline now handles that feed normally. Tidy repairs all the resulting crossed elements.

## Evidence and scope

232 independent source-verified saves bounded the change. 162 differed before the correction and 70 already agreed. The round pins a representative subset, including all changed corpus inputs. The corpus pairs are p00032/di01, p00131/dk01, p00159/dk02, p01246/cz01, p01470/cz02, p01728/dm01, p04848/di02, p05058/cz03, p05873/cz04, p06027/di03, p06188/cz05 and p06457/cz06. Only dk01 and dm01 bind local tab indices and the asset path to saved widget IDs and the versioned CDN. Their entire captured HTML, including script references, remains pinned.

## The REFCORR151 reduction

Authenticated read-back of the two original pages cited for issue #279 gives different inputs from the archived reduction. Both pages are included unchanged as wt01 and wt02. [w45-s7-26](https://sandbox-for-codex.wikidot.com/w45-s7-26) contains a literal scored item with attributes and the words alpha210 and beta211. [w45-s7-min-12](https://sandbox-for-codex.wikidot.com/w45-s7-min-12) contains a note with literal alignment markup after the list. They now reproduce all 853 and 87 characters respectively. Neither contains the disputed standalone collapsible.

dh01 appends a separate marker paragraph to the exact reduction. dj01 and dj10–12 independently confirm the same item at EOF without any marker. The override ledger replaces only the current expectation for i279-collapsible-lead-scored-ol-blank-li. The 14 original before and after records stay intact. The predecessor runs in an archive with the contemporary Newline and Paragraph rules.
