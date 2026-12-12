# REFCORR201 — Wave 80 Slot 3 (#463, #464, #465)

Live-verified fixes for explicit-list (`[[ul]]`/`[[ol]]`/`[[li]]`) interactions with downstream `Deflist`, trailing loose text after `Clearfloat`/`Horiz`, and multi-newline loose text before `[[li]]` (`sandbox-for-codex.wikidot.com`, Account C, slugs `w80-s3-*`, 14/14 live-verified byte-exact against saved pages via authenticated GET `#page-content` and `viewsource/ViewSourceModule` saved-source verification, base `ffd5f196822e0cc5fe7599237c3eb643aca2e0cf`).

## Fixes

- **#463 (`ExplicitListParser.php`)**: In `Text_Wiki_Internal_ExplicitListParser::formatLiChunk()`, recognize single-line `: ` Deflist segments followed by another segment (such as `Blockquote`, `Horiz`, or blank-line prose) whose trailing `\n` was consumed by `splitExplicitItemSegments()`, restoring the trailing `\n` so downstream `Deflist` matches instead of wrapping the line in `Paragraph` tokens. Also track `$prevWasDeflist` so a trailing prose segment directly following a Deflist segment inside `[[li]]` without a trailing blank line stays bare when `$skipLastAfterBlockquote` is active.
- **#464 (`ExplicitListParser.php`)**: At `[[/li]]` close, preserve the `\n\n` boundary and set `loose_tail_blank_line` whenever an explicit item ends with a standalone `Clearfloat` (`~~~~`) or `Horiz` (`----`) block followed by loose text before `[[/ul]]`/`[[/ol]]`, even without an extra blank line after `[[/li]]`. This lets `Paragraph` wrap the loose trailing text in `<p>...</p>` whenever content follows the list close while keeping it bare at EOF via `no_li_root`.
- **#465 (`ExplicitListParser.php`)**: Strip all trailing newlines (`rtrim($chunk, "\n")`) from loose text preceding a subsequent `[[li]]` (after the `Blockquote:end` `loose_wrapped` check), preventing blank lines authored directly or left behind by empty `[[#ifexpr 0]]`/`[[#if]]` expansions from emitting a spurious `<br />` inside the preceding `<li>`.

## Verification

- `conformance/refcorr201/verify_refcorr201.py`: 14/14 cases (3 corrections, 8 variations, 3 controls), all 14 live-verified on `sandbox-for-codex.wikidot.com` with Account C.
