# CORRECTION-REFCORR277 (`#773`, `#774`, `#775`)

## Root Causes & Fixes
1. **`#773` (`text-wiki/Text/Wiki/Internal/WikidotPageName.php`, `transliterate()`)**:
   Cyrillic hard and soft signs (`ъ`, `ь`, `Ъ`, `Ь`) were missing from the transliteration table and fell through to `' '` -> `-`. Added explicit empty-string mappings (`'ъ' => ''`, `'ь' => ''`, `'Ъ' => ''`, `'Ь' => ''`) matching live Wikidot (`[[[объект-день-семья]]]` -> `/obekt-den-sema`, `[[[ёжщъьяхїє]]]` -> `/ezsahie`).
2. **`#774` (`text-wiki/Text/Wiki/Internal/WikidotPageName.php`, `normalizePageName()`)**:
   `stripLeadingDefaultCategory()` stripped `_default:` unconditionally before `WDStringUtils::toUnixName()`, causing targets whose post-colon remainder normalized to empty (`[[[_default:日本語_ページ]]]`, `[[[_default:---]]]`, `[[[_default:   ]]]`, `[[[ _DEFAULT:日本語]]]`) to emit `/` instead of `/_default`. Restored `_default` when `_default:` was stripped and the normalized remainder is empty (while preserving `[[[_default:_]]]` -> `/_`, `[[[_default:_hidden]]]` -> `/_hidden`, and `[[[_default:foo]]]` -> `/foo`).
3. **`#775` (`wikidot-root/lib/WDStringUtils.php`, `toUnixName()`)**:
   The `^(.+):_$` branch recursively preserved chained trailing `:_` segments (`[[[a:_:_]]]` -> `/a:_:_`). Guarded the branch so chained trailing `:_` segments (`[[[a:_:_]]]`, `[[[a:_:_:_]]]`, `[[[a:b:_:_]]]`) fall through to the general normalization path and collapse to `/a` / `/a:b`, while single trailing `:_` (`[[[a:b:_]]]`) and mid-string `:_:` (`[[[a:_:b]]]`) remain intact.

## Verification
- 18/18 live-verified cases in `conformance/refcorr277/` (`w134-fix773-01`..`w134-fix773-18`, Account C, `saved_source_matches=True`).
- Full `python3 scripts/run_conformance.py --jobs 16`: 100% PASS (0 failed).
