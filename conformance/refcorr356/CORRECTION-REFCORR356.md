# REFCORR356 — Supply the titles of both existing R2 link fixtures

An empty pipe asks Freelink to look up the page title through the page peer. The reference already registers both target pages as existing. Their source strings are correct, but their titles were missing, so the peer returned the unix name. A no-pipe link still displays its authored target. An explicit label still wins.

## Independent target check

Authenticated saved-page reads on sandbox-for-codex.wikidot.com returned these document titles. ViewSource by numeric page ID returned the existing harness text in both cases.

| Page | Page ID | Document title | ViewSource |
| --- | --- | --- | --- |
| muse-probe-r2link-free-exists | 1469997695 | probe exists - Sandbox For Codex | FREELINK TARGET ONE |
| muse-probe-r2link-free-exists2 | 1469997697 | probe exists2 - Sandbox For Codex | FREELINK TARGET TWO |

The saved empty-pipe links independently show the title without the site suffix. Mixed case, spaces, fragments and new-window links still use the same normalized target. In bx16 inclusion reads both source strings while the two links on the same page read their titles. The only implementation change is to the existing title map in the offline page peer. The parser and the source map remain unchanged.

All 42 source-verified link and include pages matched after adding the missing metadata, including 15 corrections. Run python3 conformance/refcorr356/verify_refcorr356.py to replay the 18 focused captures, including a title with punctuation, explicit labels and missing pages.
