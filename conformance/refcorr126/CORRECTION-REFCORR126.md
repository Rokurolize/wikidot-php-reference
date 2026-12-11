# REFCORR126 — Wave 40 Batch B Live-Parity Fixes (#199, #200, #201, #208, #209)

## Provenance

Zero live Wikidot network calls were made in this round (`live_access_in_this_round: false`). All 5 issues are grounded in live saved-page captures on `sandbox-for-codex.wikidot.com` (`w39-s4-08`, `w39-s4-10`, `w39-s4-16`, `w39-s4-17`, `w39-s4-18`, `w39-s4-19`, `w39-s4-20`, `w39-s4-21`, `w39-s2-05`, `w39-s2-22`, `w39-s2-25`) and frozen `conformance/refcorr49/captures.json`.

## Corrections Applied

1. **`#199` (`text-wiki/Text/Wiki/Internal/WikidotPageName.php`)**:
   - Aligned `WikidotPageName::isUrl()` to live Wikidot's exact 13 lowercase external URL schemes (`http://`, `https://`, `ftp://`, `gopher://`, `news://`, `mailto:`, `mms://`, `ssh://`, `git://`, `sftp://`, `svn://`, `telnet://`, `cvs://`) matched case-sensitively via `strpos()`.
2. **`#200` (`text-wiki/Text/Wiki/Parse/Default/Freelink.php`, `text-wiki/Text/Wiki/Render/Xhtml/Freelink.php`)**:
   - Removed REFCORR122's `skipNewpage` suppression so nonexistent local links with uppercase/mixed-case opaque-scheme prefixes (`FEED:`, `MAILTO:`, `TEL:`, `Tel:`, `NEWS:`, `SMS:`) render with `class="newpage"`, matching live Wikidot saved pages.
3. **`#201` (`text-wiki/Text/Wiki/Parse/Default/Image.php`, `text-wiki/Text/Wiki/Render/Xhtml/Image.php`)**:
   - Collapsed horizontal `[ \t]+` runs in `[[image ... link="..."]]` to a single space / `%20` across local paths, external URLs, and fragments while keeping interior `\n` stripping unchanged.
4. **`#208` (`text-wiki/Text/Wiki.php`)**:
   - Accepted a literal closing delimiter (`$origin[$digitEnd] === 'L'`) in `renderLiteralUfffdRecovery()` for `\u{FFFD}<id>\u{FFFD}` token collisions, and renumbered `@<...>@` raw tokens ahead of `@@...@@` raw tokens across the full 1-indexed token range when literal `U+FFFD` is present.
5. **`#209` (`text-wiki/Text/Wiki.php`, `text-wiki/Text/Wiki/Internal/Stage2Purifier.php`)**:
   - Recorded pre-Tighten `@@@@ @@@@` empty-raw-pair paragraphs in `Text_Wiki::parse()` and shielded their `<p></p>` across Stage 2 `libtidy.so.58` via a collision-free sentinel in `render()`/`Stage2Purifier::purifyRecoveredHtml()`, preserving `<p></p>` for `@@@@ @@@@` while keeping `@@@@`, `{{ }}`, and empty `[[span]]` pruned to `""`.

## Reconciled Superseded Verifiers

Historical `captures.json`, `expected.json`, `before-render.jsonl`, and `after-render.jsonl` in prior rounds remain untouched; non-destructive reconcile addenda were added in:
- `conformance/refcorr90/verify_refcorr90.py` (restored original `class="newpage"` expectation superseded by `#200`)
- `conformance/refcorr122/verify_refcorr122.py` (reconciled 6 `skipNewpage` pins superseded by `#200`)
- `conformance/refcorr102/verify_refcorr102_port_refcorr87_54fa9c03.py` (updated `2190-image-tab` pin per `#201`)
- `conformance/refcorr49/verify_refcorr49.py`, `conformance/refcorr84/verify_refcorr84.py`, `conformance/refcorr88/verify_refcorr88.py` (reconciled `@@@@ @@@@` `<p></p>` preservation across Stage 2 per `#209`)
