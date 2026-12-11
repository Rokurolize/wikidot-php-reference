# REFCORR166 — Advanced Table Interior Blank-Line Tail Paragraph Suppression (#339)

Base commit: `8256c4e8f1`

## Issue Fixed

1. **#339** (`w53-s2-min-11`): When `Tableadv` hoists non-cell or non-row text containing a blank line inside a `[[table]]` (such as a scored `[[hcell_]]x\n\ny[[/hcell]]`, `[[cell_]]x\n\ny[[/cell]]`, inter-cell text, inter-row text, or a trailing invalid `[[row]]`), `Tableadv` preserves the raw `\n\n` in the parse stream. Previously `Paragraph::process()` skipped the leading chunk (which began with a `Tableadv` token) and wrapped middle chunks in `<p>...</p>`, but it also wrapped the final chunk before `Tableadv:rowStart`/`rowEnd`/`cellStart`/`cellEnd`/`end` in `<p>...</p>` because `runIsBlockLeadSegments()` only recognized `start`/`*_start` tokens. On live Wikidot, any paragraph run containing a `Tableadv` structural token (`rowStart`, `rowEnd`, `cellStart`, `cellEnd`, `end`) stays bare so `Tighten` collapses the blank line when no middle paragraph intervenes (`w53-s2-min-11`, `w55-s2-339-cell`, `w55-s2-339-mid-cell`, `w55-s2-339-interrow`, `w55-s2-339-trailrow`, `w55-s2-339-after`) while keeping middle segments wrapped in `<p>...</p>` (`w54-s2-diag-01`, `w55-s2-339-cell-3p`). Normal `[[cell]]` bodies remain unaffected because `Tableadv` already pads multi-paragraph cell bodies with `\n\n` around `cellStart`/`cellEnd`.
