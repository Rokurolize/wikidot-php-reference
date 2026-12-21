# REFCORR369 — P7 Class A live coverage round (Gallery, Image, Iftags, OpaqueBodyInspector, Paragraph)

Adds 7 live-captured non-regression controls from `sandbox-for-codex.wikidot.com` (`wpr-p7r32-01` and `wpr-p7r32-04` through `wpr-p7r32-09`, rev `0`, `2026-12-21T02:22:05Z`–`02:22:52Z`, all `saved_source_matches: true`) matching `wikidot-php-reference` `24e7465` (`snapshot-156` + #1063/#1066) byte-for-byte after standard `gallery-box-<id>`, CloudFront `v--<hash>`, and `<![CDATA[` normalization. No parser, renderer, or existing corpus files are modified.

## Cases pinned (7)

- `refcorr369-gal-basic` (`wpr-p7r32-01`, page `1470374542`): `[[gallery size="original"]]` and `size="small"` with local, starred external, `link="*..."`, and `alt="..."` items.
- `refcorr369-gal-flickr` (`wpr-p7r32-04`, page `1470374552`): invalid and missing `flickr:` gallery items.
- `refcorr369-img-local-align` (`wpr-p7r32-05`, page `1470374556`): local `.pdf`/`.png` with/without page prefix, `size`, `link="#"`/`"#frag"`/`"SomePage"`/`"*..."`, and `<`/`>`/`=`/`f<`/`f>` alignment containers.
- `refcorr369-img-first-flickr` (`wpr-p7r32-06`, page `1470374558`): `[[image :first]]` on an attachment-free page and missing `flickr:` image.
- `refcorr369-iftags-nested` (`wpr-p7r32-07`, page `1470374559`): `[[iftags]]` positive/negative/any/nested branches.
- `refcorr369-opq-mathinline` (`wpr-p7r32-08`, page `1470374560`): `[[$ ... $]]` containing pre-tokenized rules (`Div`, `Anchor`, `Footnote`, `Size`, `Divalign`, `Comment`, `Tabview`).
- `refcorr369-para-def-heading` (`wpr-p7r32-09`, page `1470374561`): explicit list + deflist + heading transitions.

## Live-vs-reference mismatches flagged (2, not pinned here)

- `gal-local-empty` (`wpr-p7r32-02`, page `1470374545`, `2026-12-21T02:22:08Z`): `[[gallery]]` on an attachment-free saved page returns `<div class="error-block">Sorry, we couldn't find any images attached to this page.</div>` live, whereas the offline harness returns `<div class="error-block">Error selecting page.</div>` because `DB_PagePeer::selectByName()` has no stub page entry for arbitrary slugs.
- `gal-tokens` (`wpr-p7r32-03`, page `1470374549`, `2026-12-21T02:22:14Z`): gallery items whose URL contains pre-tokenized `[[span]]`/`[[size]]` (`: [[span]]x[[/span]]`, `: [[size 90%]]pic.png[[/size]] alt="p" link="page-a"`, `: https://example.com/[[size 100%]]a[[/size]].png`) render `href=""`/`src=""` live (with explicit `link="page-a"` preserved), whereas `Gallery::itemText()` restores those placeholders back into the generated URLs. Needs a dedicated `Gallery.php` parity PR.
