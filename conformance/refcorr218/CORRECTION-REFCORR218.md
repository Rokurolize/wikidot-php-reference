# REFCORR218: Scored `[[span_]]` Never Hoists Leading Inner Horizontal Whitespace (#526)

## Summary

Fixes [Rokurolize/wikidot-php-reference#526](https://github.com/Rokurolize/wikidot-php-reference/issues/526) in `text-wiki/Text/Wiki/Parse/Default/Span.php`. In `Text_Wiki_Parse_Span::process()`, REFCORR195 (#447, #449) already suppressed trailing inner horizontal whitespace hoisting on scored `[[span_]]` (`$trailSpace = ($scored || $suppressTrailHoist) ? '' : $edge['trail'];`), but only suppressed leading inner horizontal whitespace hoisting when `$suppressLeadHoist` was true (after a collapsed line break). Live Wikidot never hoists leading inner horizontal whitespace outside `<span>` for scored `[[span_]]`, whether the body is attributed, unattributed, tab-padded, multiline, or whitespace-only.

## Fix

In `text-wiki/Text/Wiki/Parse/Default/Span.php` (`process()`), change:

```php
$leadSpace = ($scored || $suppressLeadHoist) ? '' : $edge['lead'];
```

Because `WikidotInlineEdgeHelper::emptyAtom()` also receives `$leadSpace` for whitespace-only attributed and unattributed spans, this single change eliminates both the leading hoisted space before `<span>` and the spurious space emitted for inline whitespace-only scored spans (`a[[span_ class="w"]]   [[/span]]b` -> `<p>ab</p>`). Plain unscored `[[span]]` keeps its existing hoisting behavior unchanged.

## Superseded Synthetic Pins

Two synthetic (non-live-captured) control pins in `conformance/refcorr146/` (`i268-ctrl-scored-span-body-leading-space-same-line` and `i268-ctrl-scored-span-ws-only-body`) assumed scored `[[span_]]` hoisted leading inner spaces inline. Live Account B captures `w93-s2-05` (`i526-scored-span-multiline-lead-space`) and `w93-s2-06` (`i526-scored-span-ws-only-refcorr146`) in `conformance/refcorr218/captures.json` prove live Wikidot drops those leading inner spaces. `conformance/refcorr146/verify_refcorr146.py` records both cases as superseded by REFCORR218 without altering frozen historical evidence files.

## Provenance

All 12 cases (`6` corrections, `2` variations, `4` controls) were live-verified on `sandbox-for-codex.wikidot.com` using Account B (`w93-s2-01` through `w93-s2-12`) on 2026-12-13 with `saved_source_matches=True` and rendered HTML read via authenticated AMC `list/ListPagesModule` `%%content%%`.
