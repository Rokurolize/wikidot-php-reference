# REFCORR358 — Pair advanced tables at complete row and cell boundaries

## Why the outer match matters

A malformed first table with a valid row and stray text after it can consume the next table's closing sequence. With no later complete tail the same opener stays literal and allocates no rows (REFCORR355). The saved pages in `bu` vary the gap, the damaged boundary and the number of following tables. The inline math marker inside an email label makes its token ID visible as reversed digits, including cases in which Tidy hides an earlier boundary.

The original recursive grammar requires a first row and cell and a final cell, row and table closer. An intervening cell body may absorb any apparent delimiter. Matching these outer boundaries is sufficient because a single cell body can consume the entire intervening sequence. A whitespace-introduced table head can extend past an earlier `]]` until the row and cell match. A bare head cannot. Row and cell heads stop at a closing bracket.

Use the memoized paired scanner for this grammar. A completed nested match is atomic. If it leaves the parent without a closer, the scanner can demote the nested opener to text. In `co01` a whitespace-introduced opener in the first table could reach into the second. Reconsidering a successful inner match to release a different tail would combine the two tables and place the marker at 17. The saved page shows two tables and slot 23. The original recursive expression with an atomic recursive call and the scanner agreed on 70,000 generated short inputs. The scanner also protects earlier matches from recursive pattern exhaustion on incomplete input.

Resolve nested tables first, then split rows and finally cells. Only the cell closer determines the header flag. A multi-paragraph cell keeps its indentation around the inner table (`cf13`). After parsing, scored wrappers can release paragraph suppression without rewriting those gaps. Tidy still performs HTML repair.

## Evidence and historical context

The focused comparison covered 346 verified pages with 159 changed outputs. Three additional saves with normalized source were excluded. This round pins a subset, including `by01` for the sole changed corpus page p06830. The `cc` pages place the synthetic controls from REFCORR85, REFCORR118 and REFCORR340 before an independent marker paragraph. `ce06` checks the isolated REFCORR36 cell reduction. The original canonical content checks still pass.

The original REFCORR95 p30 fragment at revision 1548881466 was inside a 30-case batch. Two authenticated reads of page 1470238812 agreed on the entire 4,047-byte source and 5,084-byte rendered fragment (`pwave01`). The earlier p10 table crosses a blockquote boundary. `ch02` reproduces the historic p30 bytes with only p10 and p30. `ch01` keeps the p30 div alone, and `cf01` tests the source alone before a marker. Both standalone saves nest the table inside the cell. The ledger records the standalone result and the full historic page is pinned separately.

The 62 before-render checks in REFCORR123, REFCORR129 and REFCORR205 replay complete predecessor trees. Their frozen TableadvHelper files depended on the former parser's call sites. Original evidence stays intact.
