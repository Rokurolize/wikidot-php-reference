# REFCORR421: included pages, users and an existing page that the harness did not know

138 confirmed entries of probe queue 2 differed from live only because the harness lacked data that live has. No parser or renderer code changed.

- **Pages (119 entries).** `[[include]]` printed "does not exist" for pages that exist. `harness/live-pages/` has 111 more sources, and its README says where each comes from.
- **Users (18 entries).** 343 accounts seen in captures are now in `harness/live-users.json`. For 107 of them the captures only show `[[user]]`, which has no picture, so their `avatar` is null.
- **Existing pages (1 entry).** A link to `scp-231` is not a `newpage` link, because the sandbox has a page of that name. The harness now counts a page as existing if its source is in `harness/live-pages/sandbox-for-codex/`.

Three table framing pins had recorded the error message for pages that are now there: `7ring`, `fragment:scp-3272-1` and `fragment:scp-5153-2`. They are superseded.

The regression cases are the saved pages `wpr-bh-mq2s-mq2-0489` (page 1470411831, revision 1549288149, 2026-12-28T11:56:16Z) for an include, `wpr-bh-mq2s-mq2-0442` (page 1470410924, revision 1549285412, 2026-12-28T08:09:41Z) for a user, and `wpr-bh-mq2s-mq2-1359` (page 1470405799, revision 1549267788, 2026-12-27T06:58:14Z) for the link. No page was saved for this round. The sources of seven pages were read once each through ViewSource, because the local corpus did not have them.
