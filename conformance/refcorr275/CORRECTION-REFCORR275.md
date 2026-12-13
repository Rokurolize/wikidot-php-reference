# CORRECTION-REFCORR275 (`#768`)

## Root Cause
`WDStringUtils::toUnixName()` (`wikidot-root/lib/WDStringUtils.php`) previously called `trim()` before converting spaces/unmapped characters to `-`, and applied `^_` -> `:_` and `(?<!:)_` -> `-` before collapsing leading hyphens (`^\-*`) and colon-adjacent hyphens (`:-`, `-:`), while retaining `_` even when no `[a-z0-9]` followed it after hyphens or non-ASCII characters.

Live Wikidot probing across 16 primary cases (`w132-fix768-01`..`w132-fix768-16`) plus diagnostic boundary probes established live's exact `toUnixName` semantics:
1. A lone `_` (`[[[_]]]`) or a trailing `:_` after a non-empty, non-underscore prefix (`[[[cat:_]]]`) is preserved verbatim (`/_`, `/cat:_`).
2. When `_` is preceded or followed by hyphens, spaces, extra underscores, or transliterated non-ASCII characters with no `[a-z0-9]` in that segment (`[[[日本語_ページ-テスト]]]`, `[[[_日本語]]]`, `[[[ _日本語]]]`, `[[[cat:_ページ]]]`, `[[[日本語:_ページ]]]`, `[[[日本語_]]]`), the underscore is stripped (`/` or `/cat`).
3. Leading or colon-prefixed runs of `[-_]` containing `_` before `[a-z0-9]` (`[[[---_abc]]]`, `[[[日本語---_abc]]]`, `[[[!!!_abc]]]`, `[[[cat: _abc]]]`) normalize to a single leading `_` (`/_abc`, `/cat:_abc`).

## Fix
Updated `WDStringUtils::toUnixName()` in `wikidot-root/lib/WDStringUtils.php` without modifying any other rule.

## Verification
- 16/16 live-verified cases in `conformance/refcorr275/` (`w132-fix768-01`..`w132-fix768-16`, `saved_source_matches=True` on Account C).
- Full `python3 scripts/run_conformance.py --jobs 16`: 100% PASS (0 failed).
