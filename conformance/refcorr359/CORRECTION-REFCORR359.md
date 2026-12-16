# REFCORR359 — Keep table markup visible at explicit list boundaries

## Evidence

Each case is an independent sandbox-for-codex save with an exact authenticated ViewSource read-back. The verifier checks the full saved fragment, including the reversed math token number in the email label where present. The 171 targeted pages cover root and table contexts, including 87 corrections relative to 1a574c1. A separate series on tokenized containers (including bw27–bw29) still exposes different behavior in scoped items.

## Rule order

List runs before Deflist and Tableadv. A prospective cell can affect the list layout but its raw delimiters have no token depth. In bo03 the unscored list consumes one LF, leaving the cell and row closers on the last definition line. The definition now ends after those closers, so the row no longer forms a complete table. A second LF in bo04 separates the definition and leaves the table intact. The scored form consumes the whole LF run before a raw closing tag. Even a nonexistent tag has this effect (cs09 and cs14). The same opening spelling and ordinary prose bound this behavior in cs10 and cs13.

The scored opener joins the cell head directly. Blank lines inside an item can still end a paragraph. In bk05 that paragraph crosses the list start in Stage 1. Synthetic separators would shift later token IDs even where Tidy discards the paragraph. Compare cs06 and cs08 with the unrecognized cell spellings in cs01 and cs03. The same removal of a synthetic separator after root prose is visible without a cell in cq21–cq24.

## Differential

Against 1a574c1, 11,998 pre-existing cases have no expansion drift. 61 token tables and 34 raw renders change. Tidy reduces the final changes to p03744 and p03812. The complete corpus sources were independently saved as bs01 and bs02 and both match exactly. The Stage 2 implementation is unchanged.
