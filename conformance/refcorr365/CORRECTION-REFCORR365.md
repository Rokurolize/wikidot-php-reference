# REFCORR365 — Keep authored row boundaries in explicit lists

## Saved evidence

We compared 148 source-verified saved pages with c94b7e4 and the revised parser. There are 86 corrections and 60 unchanged matches. All 24 final dw holdouts agree. The round retains all corrections and representative variations and controls. The offline verifier compares complete fragments including the reversed token placeholders in email labels. Two compound probes, du21 and dv24, still disagree on the marker alone. Both contain an alignment block and both disagreed before this change. du21 improved from four excess tokens to two. dv24 changed from two excess tokens to two missing tokens. They are excluded from the agreement count and need separate isolation.

## Row termination

The Table expression starts at a line feed followed by two pipes. It consumes the line feed after the final row. Explicit list parsing must leave that boundary in the source. A list closer on the following line then falls outside the matched table, even if another item follows. A closer immediately after the last pipes stays in the row tail. The regular cell loop ignores that tail, including any list placeholders there. Compare dt13 and dt17, then du04 through du11 for the nested case.

A scored list opener can join the preceding pipe row. Do not add a separator token or force the closing list to suppress paragraph handling solely because a previous line contains pipes. Loose lines in a scored list still reach Table. Premature conversion to Newline made a row literal in dt21 through dt24. The subsequent dw probes vary the preceding line, footnotes, later lists and loose bodies.

The inherited rule callback now handles all matched tables. It restores a paragraph boundary after the table regardless of enclosing list depth. In dr03 and ds01 the literal closing tag after a crossed list belongs in its own paragraph. In ds30 the next pipe line remains literal. No Stage 2 configuration or repairs change.

## Replay

Both changed corpus inputs agree with independent saves du01 and du02. The REFCORR144 control ctrl-nested-outer-mid-li was an offline expectation that discarded the rest of the list. du03 appends a marker to that exact source and confirms the second outer item and closing tags. The ledger replaces only the current expectation. The archived after record is checked against its original expectation.

The 53 before-render records in REFCORR157, REFCORR170 and REFCORR208 depend on the matching table and list implementations. Each verifier now checks the frozen files against its original predecessor archive and runs the original tree in isolation.
