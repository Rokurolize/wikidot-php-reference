# REFCORR430: any whitespace may follow a module opener on its line

Live serves `[[module Rate]]` when a vertical tab stands between `]]` and the line break. The reference allowed only spaces there and printed the tag as text. The rule now takes `\s*\n` after the opener.

This also explains the blank body of [REFCORR88](../refcorr88/CORRECTION-REFCORR88.md) without a condition of its own. The whitespace runs over the blank lines, so nothing is left for a body and the closer stays as text. That condition is removed.

Whitespace in the ASCII sense only: captures with U+0001 (`MQ2-0182`), a no-break space (`MQ2-0782`) or U+2028 (`MQ231`) after the opener still print the tag as text. Form feeds are accepted by the same pattern, but no capture has one in this place. Nor does a capture cover two closers after a blank body, `[[module X]]`, blank line, `[[/module]]`, text, `[[/module]]`. The module now takes the text up to the second closer there, as it already does without the blank line. 8,399 distinct live pages in the local corpus have a blank line after a module opener, and none of them renders differently.

The regression case is saved page `wpr-bh-mq2s-mq2-1337` (page 1470413442, revision 1549293749, 2026-12-28T18:46:16Z). No live access was used in this round.
