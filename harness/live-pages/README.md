# Captured page sources

The pages that `[[include]]` reads on the live sites, one file per page: `<site>/<rawurlencode(page name)>.wikidot.txt`. `ref_live_page_source()` in `harness/ozone-stubs.php` reads them on demand, so a page can be added by adding its file. A page that is not here renders as "does not exist", exactly as a missing page does on live, so check that a missing include is really missing before trusting such a render.

The files hold the page source byte for byte as Wikidot serves it, and must not be reformatted.

- `scp-wiki/` and `scp-int/`: the components, themes, info pages and articles included by the queued captures, from the maintainers' local corpus of the live sites. The newest page revision among them is from 2026-10-28.
- `05command/tech-hub-tag-list`: page 1306986460, revision 1549199144 (2026-12-23T00:28:47Z), sha256 `d8c5d424...`, read through ViewSource.
- `sandbox-for-codex/system:page-tags`: page 1468644235, revision 1543860076 (2026-05-12T10:24:28Z), sha256 `b28a4b10...`, read through ViewSource.
- `sandbox-for-codex/wpr-bh-incdepth-1`..`12`: REFCORR420 chain pages (revisions 0, 2026-12-28T07:47:04Z–07:57:48Z), byte-for-byte from `handoff-incdepth-capture.json` (`saved_source_matches: true`).

## License

Pages from the SCP Wiki, SCP International and 05 Command are by their respective authors and are licensed under [CC BY-SA 3.0](https://creativecommons.org/licenses/by-sa/3.0/). The original of `<site>/<page>` is at `https://<site>.wikidot.com/<page>`, where its page history names the authors.
