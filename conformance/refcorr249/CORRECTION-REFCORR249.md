# REFCORR249 — Fix Anchor (#665) & Anchor/Divalign/Paragraph (#666) live-parity divergences

## Issues Fixed
- **#665** (`Anchor.php`): Invalid-name anchors closed by three brackets (`[[# a b]]]`, without a preceding `[`) were forced to literal text (`<p>[[# a b]]]</p>`) by the `$residualCloser && !$precededByBracket` branch in `Anchor::parseNamedAnchors()`, whereas live Wikidot renders the `invalid_named` pseudo-link followed by the trailing `]` (`<p>[<a href="javascript:;">a b</a>]]</p>`).
- **#666** (`Paragraph.php`): Inside `[[=]]`/`[[<]]`/`[[>]]`/`[[==]]` (`Divalign`), a named anchor `[[# x]]` followed by `
` and a scored `[[a_ ...]]` omitted the `<p>...</p>` wrapper locally because `Divalign::process()` wraps its body in `

` after `Anchor` runs, just like `Tabview`, `Collapsible`, and unscored `Div`, but `Paragraph::collectScopedScoredAnchors()` did not track `Divalign` scopes.

## Fixes
1. `text-wiki/Text/Wiki/Parse/Default/Anchor.php`: remove the `$residualCloser && !$precededByBracket` literal-bypass branch in `parseNamedAnchors()` so invalid-name `[[# ...]]]` emits the `invalid_named` token followed by the residual `]`.
2. `text-wiki/Text/Wiki/Parse/Default/Paragraph.php`: include `Divalign` in `$hasScopedAnchorContainer` and track `$divalignDepth` in `collectScopedScoredAnchors()` so scored `[[a_ ...]]` inside `Divalign` preserves its `<p>...</p>` wrapper (unless followed by a bare block in `$scoredBeforeBlock`).

## Verification
- 16 live-verified cases (`rc249-01`..`rc249-16`) captured on `https://sandbox-for-codex.wikidot.com` (`w109-rc249-01`..`w109-rc249-16`, Account B, `saved_source_matches=True` on 16/16).
- Verified offline via `conformance/refcorr249/verify_refcorr249.py` and full `scripts/run_conformance.py --jobs 16`.
