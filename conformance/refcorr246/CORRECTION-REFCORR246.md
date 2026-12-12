# REFCORR246 — Fix Anchor (#657) & ExplicitList (#658) live-parity divergences

## Issues Fixed
- **#657** (`Anchor.php`): Named anchor `[[# name]]` followed by `\n` (or `\n\n`) and scored `[[a_]]` emitted a spurious `<br />\n` (or `<p>` split) locally because `$prevIsAnchor` matched all `Anchor` tokens instead of excluding named-anchor tokens (`isset($atok[1]['name'])`).
- **#658** (`ExplicitListParser.php`): Mixed-case scored/unscored outer `[[UL_]]`/`[[OL_]]`/`[[UL]]` wrapping mixed-case inner `[[Ol]]`/`[[Ul]]`/`[[Ol_]]` + `[[Li]]...[[/Li]]` reinjected the inner opener raw tag when closing the outer frame (even though the inner frame had already absorbed its own closer), emitted a spurious `Newline` after the inner absorbed closer, and skipped trailing-newline trimming before the outer scored closer when `$has_li` had been propagated up.

## Fixes
1. `text-wiki/Text/Wiki/Parse/Default/Anchor.php`: exclude named-anchor tokens (`!isset($atok[1]['name'])`) in the `$prevIsAnchor` guard so scored `[[a_]]` joins flush onto a preceding `[[# name]]`.
2. `text-wiki/Text/Wiki/Internal/ExplicitListParser.php`:
   - Do not reinject `$stack[$i]['raw']` during closer-override demotion when `$stack[$i]['absorbed_close']` is already set.
   - Trim trailing newlines before any scored uppercase absorbed closer (`!empty($stack[$foundIdx]['scored'])`), regardless of propagated `has_li`.
   - Suppress the post-closer `Newline` token on an absorbed unscored uppercase closer nested inside an enclosing uppercase list frame (`$foundIdx > 0 && !empty($stack[$foundIdx - 1]['is_upper'])`).

## Verification
- 16 live-verified cases (`rc246-01`..`rc246-16`) captured on `https://sandbox-for-codex.wikidot.com` (`w106-rc246-01`..`w106-rc246-16`, Account A, `saved_source_matches=True` on 16/16).
- Verified offline via `conformance/refcorr246/verify_refcorr246.py` and full `scripts/run_conformance.py --jobs 16`.
