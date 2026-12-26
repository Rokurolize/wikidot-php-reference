# REFCORR393: includes read the live pages

An `[[include :scp-wiki:...]]` of a page the harness did not know rendered the "does not exist" error block. That is right for a missing page, but these pages exist. `harness/live-pages/` now holds the captured sources of all 45 pages the queued captures include, directly or through another include, and `DB_PagePeer` reads them on demand. Its README lists where they come from and their license.

With the components in place, four smaller differences showed up:

- **Space before an embed.** Live prints `</iframe> <iframe`, the reference `</iframe><iframe`. Live's embed output starts on a new line, which Tidy drops at the start of a block and keeps as one space after inline content. `Render/Xhtml/Embed.php` now does the same. All 1,110 neighbouring iframe pairs in 6,000 pages of the local corpus have exactly one space.
- **Image after a broken image.** `[[image Page3.png] ]` followed further down by `[[image Page4.png]]` was matched as a single image and rejected, which left both literal. The image head can no longer run across another rule's token, so the second image renders.
- **`[[module CSS show="true"]]`** also prints its stylesheet as a highlighted code block.
- **ListPages, TagCloud and PagesByTag** inside the components are replayed from page recordings, as in REFCORR391.

In the table framing round, three pinned renders contained error blocks for pages that exist on live. They are superseded; the round's assertions against live HTML pass unchanged.

The regression case is saved page `wpr-bh-mq261226-106` (page 1470397873, revision 1549246607, 2026-12-26T06:04:31Z). The verifier renders it under that page name and compares it with the captured HTML. No live access was used in this round.
