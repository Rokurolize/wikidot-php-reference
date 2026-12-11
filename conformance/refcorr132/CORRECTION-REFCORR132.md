# CORRECTION-REFCORR132: Wave 41 Slot 5 live-parity fix (#217)

REFCORR132 resolves the live-verified `Gallery` URI/HTML escaping divergence filed from the Wave 40 parity sweep against `sandbox-for-codex.wikidot.com` (`Rokurolize/wikidot-php-reference#217`, witnesses `w40-s7-19` and `w40-s7-28`) and pins offline regression coverage for all affected paths and controls. All verification ran 100% offline (`OFFLINE_LOCK=1 WIKIDOT_LIVE_DISABLED=1`) using the saved-page live HTML recorded in issue `#217`.

## Summary of fix

- `#217` (`text-wiki/Text/Wiki/Render/Xhtml/Gallery.php`): Add `escapeUriAttr()` to `Text_Wiki_Render_Xhtml_Gallery` and apply it to both `$href` and `$src` before emitting `<a href="...">` and `<img src="...">` (in both explicit-source mode and local-attachment mode):
  1. Collapse ASCII space/tab runs (`/[ \t]+/`) to `%20` (matching `Image.php` and live's `java%20script:alert(1)`).
  2. Percent-encode non-ASCII bytes (`0x80`–`0xFF`) as uppercase `%XX` via `Text_Wiki_Internal_WikidotUri::encodeNonAscii()`.
  3. HTML-escape attribute values with `htmlspecialchars($uri, ENT_COMPAT, 'UTF-8')` so `&`, `"`, `<`, `>` emit `&amp;`, `&quot;`, `&lt;`, `&gt;` instead of raw characters that break HTML attributes and cause Stage 2 `libtidy.so.58` purification to bail out.
