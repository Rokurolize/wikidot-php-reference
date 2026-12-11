# REFCORR165 — Explicit List Post-Close Blank-Line Inline Tokens (#337) & Interior Blank-Line Trailing Segment (#338)

Base commit: `27bbc030a0`

## Issues Fixed

1. **#337** (`w53-s2-min-05`): Blank line after `[[/ul]]`/`[[/ol]]` before an early-tokenized inline construct (`Raw` `@<...>@`, `Rawold` `@@...@@`, `Span:start`, `Anchor:start`) fell through `ExplicitListParser::finalizeExplicitListBoundaries()` because `$rest[$nlLen] === $delim`, leaving `\n\n` for `Paragraph` to wrap in `<p>...</p>`. Joining these inline tokens at the blank-line boundary emits `<br />` (unscored) or bare inline output (scored) matching live Wikidot (`w53-s2-min-05`, `w54-s3-337-rawold`, `w54-s3-337-scored-raw`, `w54-s3-337-ol-raw`, `w54-s3-337-span`, `w54-s3-337-anchor`).
2. **#338** (`w53-s2-min-07`): Blank line inside a root `[[li]]` with same-line leading content (`[[li]]**b**\n\nbeta\n[[/li]]`) wrapped the final segment in `<p>...</p>` unconditionally in `ExplicitListParser::formatLiChunk()`. On live Wikidot, middle segments get `<p>...</p>` (`w54-s3-338-plain-3p`), and the final segment only gets `<p>...</p>` when followed by a container boundary (`[[div]]`, `[[note]]`, `[[collapsible]]`, `[[span]]`, `[[size]]` — `w54-s3-338-in-div`) or a real blank line + content after `[[/li]]`/`[[/ul]]`; otherwise it collapses without `<p>` (`w53-s2-min-07`, `w54-s3-338-plain-same`, `w54-s3-338-bold-nonl`). (Note: `li_leading_nl` preserves legacy offline controls in `refcorr102`, `refcorr111`, and `refcorr143`.)
