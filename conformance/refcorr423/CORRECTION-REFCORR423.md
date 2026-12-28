# REFCORR423: the listing of `[[module CSS show="true"]]` goes through Tidy

`[[module CSS show="true"]]` prints its stylesheet as a code block. The harness serves that listing after Tidy has run over the page, so it kept the raw output of the highlighter. Live shows the bytes that Tidy leaves. `ref_serve_css()` in `harness/module-runtime.php` now runs the listing through Stage 2 by itself. Eight confirmed entries of probe queue 2 differed for this reason.

The regression case is saved page `wpr-bh-mq2s-mq2-0696` (page 1470411941, revision 1549288546, 2026-12-28T12:32:10Z). No live access was used in this round.
