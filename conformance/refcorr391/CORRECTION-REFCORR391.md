# REFCORR391: module output is served, not suppressed

Live replaces every module call with the module's output. `Render/Xhtml/Module.php` returned an empty string for 34 module names instead of the usual `þmodule ...þ` marker, so `[[module RecentThreads]]` and `[[module RecentPosts]]` disappeared from the page.

The renderer now emits the marker for every known module, and `harness/module-runtime.php` plays the serving layer's part after Tidy, where live does it. It runs only when the case names its page, because the output belongs to a page:

- `RecentThreads` prints `later.` on every captured page.
- Other modules print the state of the live site (forum posts, page lists), which cannot be computed offline. Their output is replayed from `harness/live-modules/<page>.json`. `scripts/record_live_modules.py` creates that file from a capture, and refuses if the page differs from the capture anywhere outside the modules.
- Without a recording the marker stays visible, so a missing fixture cannot pass for an empty module.

Renders without a page name behave as before. In `refcorr380` the recorded output makes the whole saved page match, where the pin used to cut the modules out.

The regression case therefore checks that the marker reaches the serving step and that nothing around it moves. It does not check the forum listing itself, which is recorded.

The regression case is saved page `wpr-bh-mq261226-89` (page 1470397583, revision 1549245849, 2026-12-26T05:12:24Z). The verifier renders it under that page name and compares it with the captured HTML. No live access was used in this round.
