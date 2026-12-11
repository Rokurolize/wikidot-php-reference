# CORRECTION-REFCORR159: Wave 51 Slot 1 live-parity fixes (#303, #311)

REFCORR159 closes the final two open issues in `Rokurolize/wikidot-php-reference` (`#303` witness `w49-s7-min-17` and `#311` witness `w49-s7-min-14`), both localized to `text-wiki/Text/Wiki/Internal/ExplicitListParser.php` and backed by live Account C boundary probes (`w50-s4-303-a..c`, `w51-s1-303-span`, `w51-s1-303-anchor`, `w51-s1-303-unscored`, `w51-s1-311-scored`, `w51-s1-311-span`, `w51-s1-311-scored-noli`, `w51-s1-311-plain-noli`, `w51-s1-311-plain-scored`) on `sandbox-for-codex.wikidot.com`.

## Summary of fixes

- `#303` (`text-wiki/Text/Wiki/Internal/ExplicitListParser.php`): In `finalizeExplicitListBoundaries()`, allow scored root `[[ul_]]`/`[[ol_]]` lists to join a preceding line ending in an inline `Size`, `Span`, or `Anchor` closing token (matching plain-prose scored-lead behavior) rather than rejecting all delimiter-terminated lines, while leaving unscored lists and block closing tokens (such as `Div:end`) untouched.
- `#311` (`text-wiki/Text/Wiki/Internal/ExplicitListParser.php`): Include open `Size` tokens alongside `Span` tokens in `in_span` detection (`parse()` and `processBeforeNestedList()`), keep `<br />\n<br />` + `<p>` splitting active inside `Span`/`Size` even for scored lists (`if ($scored && !$insideSpan)` in `formatLiChunk()`), and track `li_body_start` / `li_has_nested_li` so `[[li]]` bodies containing nested literal `[[li]]`/`[[/li]]` tags pass through `formatLiChunk()` in full rather than bypassing it.
