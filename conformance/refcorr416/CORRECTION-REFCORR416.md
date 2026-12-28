# REFCORR416: 21 more pages for includes

As in REFCORR393, an `[[include]]` of a page that exists on live rendered the "does not exist" error block, because the harness had no source for it. This concerned 19 confirmed entries of probe queue 2. `harness/live-pages/` now has the 21 pages that they include directly or through another include, and its README says where they come from.

- `wpr-bh-mq2-349` shows that a missing page can do more than print an error. No error block is visible there. The included page has module tags of its own, and these decide where the `[[module Rate]]` before the include ends and how much text it takes with it.
- `wpr-bh-mq2-252` names three accounts that no earlier capture had shown. They are now in `harness/live-users.json`.
- The table framing pin `a-symphony-of-iron-and-steel` had recorded the error block of `theme:y2k`. It is superseded, and its assertions against live HTML pass unchanged.

The regression case is saved page `wpr-bh-mq2-336` (page 1470403923, revision 1549262784, 2026-12-27T01:55:03Z). No live access was used in this round.
