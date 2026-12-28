# Captured page sources

The pages that `[[include]]` reads on the live sites, one file per page: `<site>/<rawurlencode(page name)>.wikidot.txt`. `ref_live_page_source()` in `harness/ozone-stubs.php` reads them on demand, so a page can be added by adding its file. A page that is not here renders as "does not exist", exactly as a missing page does on live, so check that a missing include is really missing before trusting such a render.

The files hold the page source byte for byte as Wikidot serves it, and must not be reformatted.

- `scp-wiki/` and `scp-int/`: the components, themes, info pages and articles included by the queued captures, from the maintainers' local corpus of the live sites. The newest page revision among them is from 2026-10-28.
- `kaktuskontainer/`, `scpko/`, `snippets/`, `topia/pride-animated-source`, and `component:login-module` and `component:login-module-base` in `scp-sandbox-3/`: from the same corpus (REFCORR421).
- `scp-sandbox-3/component:acs-fork` (page 932894079, revision 986472166), `image-zoom` (page 242292987, revision 284376049) and `component:image-zoom-base` (page 242280669, revision 439489885), `topia/listusers-1` (page 896269575, revision 949270531), `listusers-2` (page 896270346, revision 942640101) and `listusers-3` (page 896271108, revision 942640865): read once through ViewSource on 2026-12-28.
- `scp-wiki/theme:foxtrot`: page 1331429924, revision 1549033913 (2026-12-14T23:10:28Z), sha256 `bcc2574c...`, read through ViewSource on 2026-12-28. The corpus has an older revision with one more CSS line.
- `05command/tech-hub-tag-list`: page 1306986460, revision 1549199144 (2026-12-23T00:28:47Z), sha256 `d8c5d424...`, read through ViewSource.
- `sandbox-for-codex/system:page-tags`: page 1468644235, revision 1543860076 (2026-05-12T10:24:28Z), sha256 `b28a4b10...`, read through ViewSource.
- `sandbox-for-codex/scp-231`: page 1470102313, revision 1548622413 (2026-11-28T03:36:18Z), read through ViewSource. Links to it are not `newpage` links.
- `sandbox-for-codex/tuftos-proposal` (page 1470102312, revision 1548622411), `scp-2317` (page 1470102314, revision 1548622415), `scp-cn-1441` (page 1470102315, revision 1548622418) and `scp-cn-1443` (page 1470102316, revision 1548622422): read through ViewSource on 2026-12-28, for the same reason.
- `sandbox-for-codex/wpr-bh-incdepth-1`..`12`: REFCORR420 chain pages (revisions 0, 2026-12-28T07:47:04Z–07:57:48Z), byte-for-byte from `handoff-incdepth-capture.json` (`saved_source_matches: true`).

## License

Pages from the SCP Wiki, its sandbox and its international sites, and 05 Command are by their respective authors and are licensed under [CC BY-SA 3.0](https://creativecommons.org/licenses/by-sa/3.0/). The original of `<site>/<page>` is at `https://<site>.wikidot.com/<page>`, where its page history names the authors.
