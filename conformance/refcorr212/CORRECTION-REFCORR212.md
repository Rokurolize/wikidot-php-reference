# REFCORR212: Scored `[[span_]]` newline collapse on Deflist, trailing spaces after `[[/span]]`, and Blockquote boundaries (#504, #506, #508)

## Issues Fixed

- `Rokurolize/wikidot-php-reference#504`: A multiline scored `[[span_]]` on a `: term : def` Deflist line collapsed its trailing newline on live Wikidot even before another `: ` line or blank line (`: t1 : [[span_]]\na\n[[/span]]\n: t2 : d2` renders `<dd><span>a</span>: t2 : d2</dd>`), whereas `Text_Wiki_Parse_Span::replaceScoredSpanEarly()` preserved the break via `$nextIsDeflistLine` / `$trailHasBlankLine`.
- `Rokurolize/wikidot-php-reference#506`: Trailing horizontal whitespace after a plain `[[span]]...[[/span]]` before `\n[[span_]]` (`[[span]]a[[/span]]   \n[[span_]]b[[/span]]`) collapses the line break into a space on live (`<span>a</span> <span>b</span>`), whereas REFCORR181's `!$afterPlainSpanClose` guard suppressed leading break collapse even when horizontal whitespace separated `[[/span]]` from the newline.
- `Rokurolize/wikidot-php-reference#508`: A scored `[[span_]]` ending a `: ` Deflist line immediately before `> ...` (such as `> [[collapsible]]` inside `[[note]]` or standalone `> quoted line`) collapses its trailing newline into the `Blockquote:start` token on live so `Deflist` swallows `<blockquote>` into `<dd>` and Stage 2 Tidy strips the empty `<blockquote>` and orphaned `</blockquote>`. In `Span.php`, `Blockquote`'s own leading `\n\n` inflated `$trailRaw` so `$trailHasBlankLine` (`substr_count($trailRaw, "\n") >= 2`) bypassed REFCORR195 `#450`'s `!$afterIsBqStart` exclusion.

## Fix Summary

All three fixes live in `Text_Wiki_Parse_Span::replaceScoredSpanEarly()` (`text-wiki/Text/Wiki/Parse/Default/Span.php`):

1. Allow leading break collapse after a plain `[[/span]]` when horizontal whitespace precedes the break (`$firstBreak > 0`).
2. Exclude `Blockquote:start` (`!$afterIsBqStart`) from `$trailHasBlankLine` so `Blockquote`'s emitted `\n\n` does not prevent trailing break collapse on `: ` Deflist lines.
3. Require `!$bodyIsMultiline` (`!$this->earlyRunHasBreak($bodyRaw)`) for `$nextIsDeflistLine` and `$trailHasBlankLine` on `: ` Deflist lines so multiline scored `[[span_]]` collapses its trailing break while preserving existing single-line `: ` Deflist pins in `conformance/refcorr102` and `conformance/refcorr114`.

Note: Live probe `w88-s2-04` (`: t1 : [[span_]]a[[/span]]\n: t2 : d2`) also collapsed on live, indicating that `refcorr102`'s synthetic `p19_deflist_two_items` and `p19_deflist_then_para` pins (outside this round's file ownership) merit a future superseding round just as `refcorr114` superseded `p19_bullet_two_items`.

## Provenance & Verification

- 14/14 cases (3 corrections, 7 variations, 4 controls) live-verified on `sandbox-for-codex.wikidot.com` via Account B (`w88-s2-01`..`w88-s2-15`, excluding `w88-s2-04`) using authenticated AMC `list/ListPagesModule` `%%content%%` with `saved_source_matches=True`.
- Verified offline via `conformance/refcorr212/verify_refcorr212.py` including temporary replay against `Span.php.before-refcorr212`.
