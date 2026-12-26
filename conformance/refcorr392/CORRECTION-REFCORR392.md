# REFCORR392: CSS, Rate and ListPages print their output

`[[module CSS]]`, `[[module Rate]]` and `[[module ListPages]]` left a `þmodule ...þ` marker in the reference where live has the module's output. That marker is what the parser hands to the serving layer, so the parser was right and the serving step was missing. REFCORR391 added the step; this round adds the outputs:

- `CSS` sends its stylesheet to the page head and leaves two line breaks in the body.
- `Rate` prints the widget of an unrated page. It is the same in all 29 places where the captures show it.
- `ListPages` lists pages of the live site and is replayed from the page's recording.

As before, only a render that names its page serves modules. The marker pinned for a CSS module in `refcorr375` is superseded, because that saved page never showed it.

The regression case is saved page `wpr-bh-mq261226-144` (page 1470398089, revision 1549247347, 2026-12-26T07:09:23Z). The verifier renders it under that page name and compares it with the captured HTML. No live access was used in this round.
