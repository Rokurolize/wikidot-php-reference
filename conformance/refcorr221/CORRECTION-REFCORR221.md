# REFCORR221: Span Empty `id`, Nested Size+Collapsible, Plain Span in Deflist, and Heading Trailing Space Before `@@@@` (#539, #540, #541, #553)

## Summary

Fixes four live Wikidot parity divergences discovered during Wave 94 Live Conformance Fuzzers #63 and #64 (`#539`, `#540`, `#541`, `#553`) strictly within `Span.php`, `Collapsible.php`, `Deflist.php`, and `Heading.php`.

## Fixes

- **`Span.php` (`#539`):** Do not elide horizontal-whitespace-only spans (`[[span id="x"]]   [[/span]]` and `[[span_ id="x"]]   [[/span]]`) into `emptyAtom` when an `id` attribute is present, so `<span id="u-x"></span>` survives Stage 2 `libtidy.so.58` purification while non-`id` attributed whitespace-only spans (`role`, `style`, `class`, `data-*`) continue to be elided.
- **`Collapsible.php` (`#540`):** Match multi-token leading/trailing runs around `[[collapsible]]...[[/collapsible]]`; when 2 or more nested `Size:start` tokens immediately wrap `[[collapsible]]`, leave `$sid = null` instead of transferring the inner size, allowing Stage 2 `libtidy.so.58` to apply live Wikidot's native outer-Size repair across folded/unfolded links and body while keeping single-`[[size]]` transfer unchanged.
- **`Deflist.php` (`#541`):** Before matching `: term : def` separators, restore hoisted horizontal edge spaces adjacent to `:` back inside plain (unscored) `Span` tokens so `[[span ...]] : [[/span]]` and `[[span ...]] : bar[[/span]]` split the Deflist term at `" : "` just like live Wikidot, while scored `[[span_]]` remains unsplit.
- **`Heading.php` (`#553`):** When a heading ends with horizontal whitespace followed by one or more empty `Raw` tokens (`+ Head2 @@@@`, `+* Head2 @@@@`, `++ Head2   @@@@`), append a trailing empty `Emphasis` token pair before the heading end token (keeping the `toc` heading text clean) so Stage 2 `libtidy.so.58` prunes the empty inline element while preserving the preceding trailing space inside `<span>Head2 </span>`.

## Provenance

All 16 cases (7 corrections, 5 variations, 4 controls) were live-verified on `sandbox-for-codex.wikidot.com` using Account B (`w95-s2-01` through `w95-s2-16`) on 2026-12-13 with `saved_source_matches=True` and rendered HTML captured via authenticated AMC `list/ListPagesModule` `%%content%%` (normalizing only `ListPagesModule`'s stripping of `id="tocN"` on headings).
