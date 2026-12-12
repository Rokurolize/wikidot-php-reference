# REFCORR210 — ExplicitList Blank-Line Strikethrough Barrier & Trailing Table Parity (`#495`)

## Root Cause

When `ExplicitListParser::formatLiChunk()` collapsed a blank line (`\n\n`) between two segments inside a `[[li]]...[[/li]]` block, it concatenated the segments directly without emitting a token boundary. Consequently, `Text_Wiki_Parse_Strikethrough` (whose non-`/s` regex ordinarily cannot cross raw newlines) matched `--...--` delimiters spanning across the collapsed blank line and rendered `<span style="text-decoration: line-through;">...</span>` instead of leaving the unmatched `--` sequences for `Typography` to render as `&#8212;`.

Two related `ExplicitListParser` behaviors also surfaced on multi-blank-line and trailing-table variations of `#495`:

- In scored explicit lists (`[[ul_]]`/`[[ol_]]`), `formatLiChunk()` skipped `<p>` wrapping for all intermediate segments when `!$insideSpan`, whereas live Wikidot wraps intermediate paragraphs in `<p>...</p>` and only keeps the final segment unwrapped.
- `hasTrailingBlankLineAfterLiClose()` treated a blank line followed by a native table (`|| ... ||`) identically for unscored and scored explicit lists, whereas live Wikidot only wraps the trailing `[[li]]` segment in `<p>` for scored lists (where `|| ... ||` remains literal prose) and keeps it unwrapped for unscored lists (where `|| ... ||` parses as a `Table` block).

## Fix

- `text-wiki/Text/Wiki/Internal/ExplicitListParser.php`: emit a `List` `explicit_empty` token tagged `blank_sep => true` whenever collapsing a blank line directly between segments in `formatLiChunk()`; restrict the scored `!$insideSpan` unwrap shortcut to `$idx === $lastIdx`; and distinguish unscored vs. scored explicit lists when a trailing blank line precedes `|| ... ||`.
- `text-wiki/Text/Wiki/Parse/Default/Strikethrough.php`: treat `List` `explicit_raw_nl` and `explicit_empty` (`blank_sep => true`) tokens as line-break barriers by temporarily injecting `\x0B\n\x0B` after each barrier token before matching `--...--` and stripping the sentinel afterward.

## Live Verification

All 10 cases (1 correction, 6 variations, 3 controls) were live-captured on `sandbox-for-codex.wikidot.com` (`w87-s1-01`..`w87-s1-10`, Account A, `saved_source_matches=true` on 10/10) and match local PHP reference output byte-for-byte (10/10).
