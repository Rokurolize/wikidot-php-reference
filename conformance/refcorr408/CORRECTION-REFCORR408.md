Live runs the module rules before Raw and Rawold, and after Code, Form and Html. The reference ran them after all of these and then imitated live's token numbers: `renumberModuleFamilyBeforeRaw()` restored the raw text inside module arguments and bodies, removed the tokens this left over, and renumbered the rest.

The restoration skipped a placeholder whose bytes also occurred in the page text. That happens by accident when a digit stands between two tokens:

    [[module ListPages]]
    @@a@@
    [[/module]]

    **x**//1//y

The module template then held `¦2¦` instead of `@@a@@`. The corpus page `scp-9481` shows this in a real ListPages template. With modules before Raw there is nothing to restore, and the renumbering is deleted.

**Why the order is Code, Form, Html, modules, Raw, Rawold.**

- An opaque span inside a module costs no token, in an argument or in the body (for example refcorr353 bi02, bi06, bf06 and bf07). A token collision names the module before a preceding raw span (refcorr70 `module-emptyraw`, `module-nonemptyraw`, `module-bodyraw`).
- A Code or Html block inside a module body stays visible, with the module's closer behind it. Those rules ran first (refcorr353 bi16, refcorr85 `1967-wikidot-code-html-reemit`, refcorr337). So Html no longer needs to restore raw text in its body (REFCORR95, REFCORR96).
- A form inside a module costs no token (refcorr353 bm05 and bm06), but a module inside a form stays literal text (bm12, bm14). Form therefore quotes its lines before the modules run, and Raw turns the lines that are left into tokens.

REFCORR70 tried to move the rules and withdrew because other output changed. That trial moved the modules before Html too. With Html in front, all 7,393 conformance inputs render as before, and so do 9,000 corpus pages except `scp-9481`.

**What is not known.** In 11 inputs the numbers of Html, Form and module tokens change among themselves. No capture shows such a number. A saved page with `[[html]]x[[/html]]`, `[[module Rate]]`, a form and `�1[[size large]]x[[/size]]` would.

The case is derived from the harness and does not claim live output. No live access was used in this round.
