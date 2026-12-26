The first `[[/module]]` after two module openers was always given to the inner one. The inner opener here is `[[module CSS]]` followed by U+2028, which is not a line that opens a module. The reference still inserted the missing newline after it, because REFCORR10 needs that when each opener has its own closer. On this page there is one closer for both, so live gives it to the outer `[[module PageTree]]`. That body holds `[[/div]]`, `[[/iftags]]` and `[!-- {$start}]`, and once they are gone the `[[iftags +component]]` opener has nothing to pair with and stays literal.

The newline is now inserted only if the next module tag behind the match is another `[[/module]]` line. If another module opens first, the plain matching order decides, as on every captured page. The `+tag` condition itself was never at fault: tag matching is unchanged.

The PageTree output is replayed from this page's recording.

The regression case is saved page `wpr-bh-mq261226-231` (page 1470398822, revision 1549249663, 2026-12-26T10:07:35Z). The verifier renders it under that page name and compares it with the captured HTML. No live access was used in this round.
