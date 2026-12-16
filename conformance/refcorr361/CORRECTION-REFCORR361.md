# REFCORR361 — Keep a single LF before an ordinary explicit list

## Evidence

Independent saves on sandbox-for-codex matched authenticated source read-back. The reversed math token number in each email label discloses paragraph allocations that are invisible after Tidy. The verifier compares the full output of every page in this round.

## Paragraph formation

Newline can handle the LF between prose and an ordinary list opener. In cw02 the initial paragraph crosses the opening ul and the closing ul. Splitting that run by synthesizing a break and a blank line allocates an extra paragraph pair. In cw06 an internal blank line closes the paragraph inside the item instead. In cw08 a following heading keeps the tail bare. In cw10–cw13 a blockquote inside the item determines where that first run ends. Earlier prose, a second paragraph and scored lists bound the change. The previously framed scoped items are handled separately.

## Corpus intersection

The only final change in 12,220 pre-existing documents is p01564. In the [complete saved page](https://sandbox-for-codex.wikidot.com/wpr-261215-yrbf-cw-01) (page 1470338245, source SHA-256 `38420d5bfa481a28875df13ee6626e06a5748017e2fab419c401a0b52c476e72`), the first line is exactly `[[blockquote]]<br />` followed by an LF and `<ul>`. The predecessor wrapped that line in a paragraph. This change corrects the lead, leaving the rest byte-identical to the predecessor. A second, independent difference after the table remains at this step. The saved page splits the two literal star pairs into separate spans at an empty div. The div renderer investigation uses this same capture for a full-page check.
