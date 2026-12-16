# REFCORR360 — Preserve paragraph runs through footnote items and list ends

## Source and observable token numbers

All cases were saved independently on sandbox-for-codex and read back through authenticated ViewSource. The math expression inside an email label makes its allocated token number visible in reverse. The verifier compares the complete saved output. The 171 targeted pages matched exactly, with 133 differences from b483a88. Separate probes cr24 and cv06 expose outstanding list opener behavior inside spans and after a single LF of prose respectively.

## First and last runs

The lead shares the footnote item opener. In cl04 the following paragraph is already a normal Paragraph token pair. The renderer supplies its own block boundary after literal text. Inserting a separate break at the first blank line costs one token, even in cases where it is later pruned. In cp20 two items each contribute that error. Consecutive blank lines, comments, actual line breaks, block bodies and explicitly placed footers vary independently.

The collected body ends with two line feeds before the item closer. An ordinary explicit list consumes one. A scored list consumes the run. Keep any remaining LF available for Newline. A paragraph run reaching the item closer stays bare. Compare cr03, cr08 and cr13 for three different leads. Only cr13 has a separate run beginning at the list opener. A paragraph starts there and ends inside the item. Tidy discards that invalid wrapper. In cp09 the old synthetic break and item separator happened to compensate numerically for a missing paragraph pair. The surrounding cases distinguish those paths. Extra text after the list, a second list or a following block can change which run gets a wrapper.

## Neighboring blocks

Div runs before List and doubles the single LF at its leading edge. Its former scan for earlier list openers guessed a break prematurely. Let List consume the padding as it does before other blocks. An unscored list followed by another explicit list also leaves a real LF for the line rules. Compare ct14–ct17, cu01–cu18 and cv20–cv27. No HTML repair was added to Stage 1. The changed corpus documents p03492 and p04579 match independent saves cv02 and ct01.

## Historical replays

REFCORR128, 130, 186, 194 and 211 previously combined old parser files with current sibling rules. Replay the full predecessor of each round, checking the frozen file map and all 73 before-render results. Historical captures and expected output are unchanged.
