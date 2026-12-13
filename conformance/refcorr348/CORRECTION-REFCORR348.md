# REFCORR348 — Oracle-Freeze Phase 5 OOD Confirmation Fix (Container-Enclosed Scored Explicit List Deflist)

All 6 cases (`refcorr348-01`..`refcorr348-06`, live slugs `gem-ood5-01`..`gem-ood5-06` on `https://sandbox-for-codex.wikidot.com`) are live-captured `#page-content` renders with `saved_source_matches: true` (exact Stage-2 byte-for-byte match, zero normalization weakening).

## Issue Fixed

- **`refcorr348-02` (`ExplicitListParser.php`)**: In an unwrapped scored `[[ul_]]`/`[[ol_]]` enclosed in a block container (`[[div]]`, `[[note]]`, `[[collapsible]]`, `[[tabview]]`), the enclosing container's trailing `\n\n` after `[[/ul]]` provides the line terminator that live `Deflist` anchors on, so `: a : b` after `> q` (even with an inline-initial `intro` line) forms `<dl><dt>a</dt><dd>b</dd></dl>` on live Wikidot. Gating `neutralizeBlockBoundaryDeflistSeparator()` on `empty($opener['in_div']) && empty($opener['in_container'])` restricts neutralization to top-level unwrapped scored lists while matching live behavior inside containers.

## Live-Verified Controls Preserved

- `refcorr348-01`: Lead text before unscored `[[ul]]` followed immediately by `[[div]]`.
- `refcorr348-03`: Block-initial scored `[[ul_]]` starting with `----` + `: a : b` inside `[[div]]`.
- `refcorr348-04`: Nested `[[ol]]` inside `[[li]]` with lead text and `[[div]]` immediately after.
- `refcorr348-05`: `[[div]]` with `[[span]] [[/span]] @<>@` followed by `[[table class="t"]]`.
- `refcorr348-06`: `Blockquote` + `Heading` + `Mathinline` + `Footnote` cross-rule control.
