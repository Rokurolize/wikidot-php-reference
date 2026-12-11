# CORRECTION-REFCORR137: Wave 43 Slot 2 live-parity fixes (#243, #244)

REFCORR137 resolves two live-verified divergences filed from the Wave 42 parity sweep against `sandbox-for-codex.wikidot.com` (`Rokurolize/wikidot-php-reference#243`, witness `w42-s7-25`; `Rokurolize/wikidot-php-reference#244`, witness `w42-s7-30`). All verification ran 100% offline (`OFFLINE_LOCK=1 WIKIDOT_LIVE_DISABLED=1`) using the saved-page live HTML recorded in issues `#243` and `#244`.

## Summary of fixes

- `#243` (`text-wiki/Text/Wiki/Parse/Default/Anchor.php`): Remove the optional closing slash `(?:\/)?` from the normal scored-anchor `$nextIsBlock` lookahead so closing block directives like `[[/div]]` are not prevented from joining onto a preceding scored `[[a_]]...[[/a]]` line. Opening block directives (`[[div_?]]`, `[[table]]`, etc.) and headings remain protected (`REFCORR94 #2461`), and the nested-anchor branch retains its existing guard so the live-pinned `REFCORR99` nested scored-anchor case (`i2626-p06-scored-nested-in-div`) remains unchanged.
- `#244` (`text-wiki/Text/Wiki/Parse/Default/Div.php`): Broaden the `_parseOnce()` `#184` guard from `/\]\]\[\[\/div$/i` to `/\]\].*\[\[\/div$/is` in both the opener acceptance check and the `$noMoreOpenerEnd` short-circuit guard. When an inner `[[div ...]]` loses its trailing newline (for example after a scored `[[span_]]` joins onto the same line), the DOTALL opener regex no longer swallows a downstream `[[/div]]` across intervening tokens, text, or newlines, allowing the enclosing `[[div]]`/`[[div_]]` to pair with the first `[[/div]]`.
