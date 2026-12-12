# REFCORR182 — ExplicitListParser / Paragraph: prose after inner markdown list inside `[[ul_]]`/`[[ul]]` before split `[[li]]` (`#406`)

## Issue Fixed
- `Rokurolize/wikidot-php-reference#406`: Prose following an inner markdown list (`# b` / `* b`) inside an explicit `[[ul_]]`/`[[ul]]`/`[[ol_]]` list dropped its `<p>` wrapper when the following `[[li]]` contained `----` (or any other blank-line split after a literal lead segment, such as an authored blank line or blockquote), and emitted `<li style="list-style: none">` instead of `<li style="list-style: none; display: inline">`.

## Root Cause
1. In `ExplicitListParser::parse()`, a pre-first-`[[li]]` chunk starting with a native list token (`# b` / `* b`) followed by trailing prose was wrapped in `explicit_none_item_start` (`<li style="list-style: none">`) ... `explicit_none_item_end`, preventing Stage 2 `libtidy` from synthesizing `<li style="list-style: none; display: inline">` as live Wikidot does.
2. In `ExplicitListParser::formatLiChunk()`, collapsing an internal blank-line split (e.g. `c\n----\nd`, `c\n\nd`, `c\n> q\nd`) inside `[[li]]` removed the `\n\n` boundary before `Paragraph` ran, causing `Paragraph::runIsBlockLeadSegments()` to treat the preceding loose prose as a bare block lead-in into the closed `explicit_item_start`..`explicit_item_end` span rather than wrapping it in `<p>`.

## Fix
- `text-wiki/Text/Wiki/Internal/ExplicitListParser.php`:
  - Leave pre-first-`[[li]]` chunks that start with a native list token (`bullet_list_start` / `number_list_start`) bare for Stage 2 `libtidy` instead of wrapping them in `explicit_none_item_start`/`explicit_none_item_end`.
  - Detect when an explicit `[[li]]` body contains an internal blank-line split after a non-empty literal lead segment (`liChunkHasSplitLiteralLead()`) and mark its `explicit_item_start` token with `'split_lead' => true`.
- `text-wiki/Text/Wiki/Parse/Default/Paragraph.php`:
  - In `runIsBlockLeadSegments()`, return `false` when the first block token is an `explicit_item_start` carrying `'split_lead' => true`, so `Paragraph` wraps the preceding loose prose in `<p>`.

## Verification
- 11 live-verified cases on `sandbox-for-codex.wikidot.com` (2 corrections + 7 variations + 2 controls): 11/11 byte-exact match, before-render replay 100% matched.
