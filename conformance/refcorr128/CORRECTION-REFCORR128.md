# CORRECTION-REFCORR128: Wave 40 Slot 5 live-parity fixes (#204-#207)

REFCORR128 resolves four live-verified divergences filed from the Wave 39 parity sweep against `sandbox-for-codex.wikidot.com` (`Rokurolize/wikidot-php-reference#204` through `#207`) and pins offline regression coverage for all four issues. All verification ran 100% offline (`OFFLINE_LOCK=1 WIKIDOT_LIVE_DISABLED=1`) using the saved-page live HTML recorded in issues `#204`–`#207`.

## Summary of fixes

- `#204` (`Parse/Default/Gallery.php`, `Render/Xhtml/Gallery.php`): Preserve `$attr['viewer']` in `Text_Wiki_Parse_Gallery::process()` and omit both the `lightbox-jquery.js` loader `<script>` and inline `jQuery(...).lightBox()` `<script>` in `Text_Wiki_Render_Xhtml_Gallery::token()` when `$options['viewer'] === 'false'` (keeping `class="with-lb"` on item anchors and keeping both `<script>` blocks for `viewer="0"`, `order="nameDesc"`, and omitted `viewer`).
- `#205` (`Render/Xhtml/Gallery.php`): Remove the extra leading `"\n"` inside the inline `<script type="text/javascript">` lightbox init block so Stage 2 `libtidy.so.58` emits live's single blank line between `//<![CDATA[` and `jQuery(function(){` instead of two blank lines.
- `#206` (`Parse/Default/Footnoteblock.php`): Skip inserting the `Footnoteitem` `parabreak` token before the first blank line in a footnote body when that blank line immediately precedes a `Math` token (whose `Parse_Math::process()` wraps `[[math]]` in `\n\n` and whose renderer starts with inline `<span class="equation-number">`), eliminating the spurious space before `<span class="equation-number">` while preserving `\n<p>` on multi-paragraph footnotes and inline-math second paragraphs.
- `#207` (`Parse/Default/Heading.php`): For numbered whitespace-only heading lines (`+ `, `++ `, `++++++   `), allocate `$this->wiki->vars['headline_id']` and register the `Heading` `start` token in `$this->wiki->tokens` before returning `''`, so `[[toc]]` emits `<div style="margin-left: Nem;"><a href="#tocN"></a></div>` and subsequent headings receive live's `#tocN` anchor numbers while the body still omits empty `<hN>` elements (zero regression on `REFCORR93` `#2396`, and unnumbered `+* ` still consumes no `tocN` ID).

## Reconciled older verifiers

- `conformance/refcorr85/verify_refcorr85.py`: Non-destructive `SUPERSEDED_REFCORR128` addendum for `1900-empty-toc-headings` (`toc1..toc4` after `+ ` allocates `toc0`).
- `conformance/refcorr103/verify_refcorr103_tabview_gallery_user_avatar.py`: Reconciled the three gallery expected strings from two blank lines after `//<![CDATA[` to live's single blank line (`#205`).
- `conformance/refcorr106/verify_refcorr106_tidy58_whitespace.py`: Reconciled `gallery-script-sep` (`#205` single blank line) and `empty-headings-concat` (`#207` `toc1..toc4`).
