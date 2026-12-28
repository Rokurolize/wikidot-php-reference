# REFCORR424: `[[include :site:page]]` for a site that is missing or private

Live looks up the site before the page, and has a message for each way in which that can fail:

- `Site <name> cannot be found.`
- `Site <name> is private and you cannot include pages from it.`

Both print the name as the author wrote it. The reference went straight to the page and said that it does not exist, with a link to create it on that site.

A site name is looked up without a `.wikidot.com` at its end and otherwise as written. `sandbox-for-codex.wikidot.com.`, with a dot at the end, is therefore not found.

The harness has no list of sites. Its `DB_SitePeer` treats each name that a site can have as an existing public site, and `sandbox` as private, as every capture shows it. Whether a site is private can change: `sandbox-for-codex` was private when `refcorr424-mq2-1454` was saved and is not in other captures. That case says so in its field `private_sites`, which `harness/batch.php` reads.

`r35-inc-dot-default` of REFCORR373 had to replace live's message with the reference's before it compared them. The two are now equal, so its verifier compares them directly, and the old pin is superseded.

The regression cases are the saved pages `wpr-bh-mq2s-mq2-0498` (page 1470411823, revision 1549288115, 2026-12-28T11:52:15Z), `wpr-bh-mq2s-mq2-1010` (page 1470411821, revision 1549288103, 2026-12-28T11:51:14Z) and `wpr-bh-mq2s-mq2-1454` (page 1470411819, revision 1549288096, 2026-12-28T11:50:14Z). No live access was used in this round.
