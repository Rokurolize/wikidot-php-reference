# REFCORR422: module recordings for 202 more pages of probe queue 2

118 confirmed entries of probe queue 2 differed from live only in the output of modules that print the state of the site. As in REFCORR417, that output is recorded for each page in `harness/live-modules/`. The other recordings are for pages that also had one of the causes in REFCORR421 or REFCORR423 to REFCORR425. No parser or renderer code changed.

`scripts/record_live_modules.py` still refuses a page that differs from its capture outside the modules, but it was too strict in two ways:

- It compared ids that Wikidot makes anew on each render, such as those of a tabview or an `[[html]]` block. It now ignores the same ones as the conformance runner.
- It expected `<div class="list-pages-box">` around every ListPages. With `wrapper="no"` live does not print it.

The case checks that the marker reaches the serving step and that nothing around it moves. It does not check the listing itself, which is recorded.

The regression case is saved page `wpr-bh-mq2s-mq2-1300` (page 1470411837, revision 1549288190, 2026-12-28T12:01:02Z). No live access was used in this round.
