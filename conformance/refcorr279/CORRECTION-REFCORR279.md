# CORRECTION-REFCORR279 (`#783`)

## Root Cause
`Text_Wiki_Internal_WikidotPageName::normalizePageName()` (`text-wiki/Text/Wiki/Internal/WikidotPageName.php`) only stripped `_default:` before `WDStringUtils::toUnixName()` via `stripLeadingDefaultCategory()`, which only allowed a finite leading-byte set (`Cf`, `White_Space`, `BOM`, `*`, `U+001B`, `U+2065`). When leading colons, punctuation, or non-ASCII characters preceded `_default:` (`[[[:_default:a]]]`, `[[[::_default:a]]]`, `[[[-_default:a]]]`, `[[[!_default:a]]]`, `[[[日本語_default:a]]]`, `[[[日本語:_default:a]]]`, `[[[:_default:_hidden]]]`), `toUnixName()` stripped those leading characters and exposed `_default:` in the resulting slug, which was never stripped.

## Fix
In `WikidotPageName::normalizePageName()`, when `stripLeadingDefaultCategory()` did not already strip `_default:` and `toUnixName()` produces a `_default:`-prefixed slug, strip `_default:` once before 60-byte truncation (collapsing `:_default:_` to `_default`, while preserving `#774` `[[[_default:日本語_ページ]]]` -> `/_default` and `[[[_default:_default:a]]]` -> `/_default:a`).

## Verification
- 14/14 live-verified cases in `conformance/refcorr279/` (`w137-fix783-01`..`w137-fix783-14`, Account C, `saved_source_matches=True`).
- Full `python3 scripts/run_conformance.py --jobs 16`: 100% PASS (0 failed).
