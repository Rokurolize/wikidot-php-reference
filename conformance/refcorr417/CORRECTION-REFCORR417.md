# REFCORR417: module recordings for the pages of probe queue 2

66 confirmed entries of probe queue 2 differed from live only in the output of modules that print the state of the site, mostly the `[[module ListPages]]` in `component:license-box` and `component:author-page`. That output cannot be computed offline. REFCORR391 introduced a recording for each page, and these pages had none.

`harness/live-modules/` now has recordings for them, and for four pages of REFCORR416 that also contain such modules. `scripts/record_live_modules.py` made them all. It refuses a page that differs from its capture anywhere outside the modules, so no other difference is hidden in a recording. No parser or renderer code changed.

The case checks that the marker reaches the serving step and that nothing around it moves. It does not check the listing itself, which is recorded.

The regression case is saved page `wpr-bh-mq2-193` (page 1470400478, revision 1549256149, 2026-12-26T17:58:31Z). No live access was used in this round.
