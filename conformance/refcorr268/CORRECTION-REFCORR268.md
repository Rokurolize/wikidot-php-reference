# REFCORR268: `Anchor.php` Sibling-Anchor Follow-Up Fixes (#737-#740)

- **Date**: 2026-12-13
- **Issues**: `Rokurolize/wikidot-php-reference#737`, `#738`, `#739`, `#740`
- **Live Verification**: 18/18 cases captured on `https://sandbox-for-codex.wikidot.com` (`w123-fix737-01`..`w123-fix737-18`, Account C, authenticated AMC `list/ListPagesModule` `separate=yes` `%%content%%`, `saved_source_matches=true`).

## Root Causes & Fixes (`text-wiki/Text/Wiki/Parse/Default/Anchor.php`)
1. **#737** (`rc268-01`..`04`): On follow-up sibling passes (`$pass > 0`), standalone scored `[[a_]]` anchors were consuming trailing `\n` at line end, destroying the newline required by `List.php` for `# ` / `* ` list items. Gated trailing-newline consumption on `$pass === 0`.
2. **#738** (`rc268-05`..`08`): When an outer `[[a]]` contained an unclosed sibling inner `[[a]]` followed by a closed sibling inner `[[a]]...[[/a]]` and the outer `[[/a]]`, balanced-depth lookahead alone incremented `$relDepth` twice and failed to reach the outer closer. Added a non-recursive fallback scan (`$balancedMode = false`, capping `$relDepth` at 1) when balanced-depth matching finds no closer, while preserving balanced nested pairs and unclosed-outer negative controls.
3. **#739** (`rc268-09`..`12`): Outer unscored `[[a]]` with blank-line-separated inner tail ending in `\n[[/a]]` followed by `\n\n` dropped `<br />` before `</p>`. Allowed `strpos($emitConsumed, "\n\n") !== false` when `$source[$nextPos] === "\n"` in the unscored tail-newline check.
4. **#740** (`rc268-13`..`18`):
   - Outer scored `[[a_]]` whose sibling tail ended in `[[a_ ...]]...[[/a]]\n[[/a]]` converted the trailing `\n` into `<br />`; stripped that trailing `\n` without emitting `<br />` when `$matchHasSiblings` is true.
   - Sibling inner scored `[[a_]]` parsed on follow-up passes (`$pass > 0`) registered in `scored_anchors` and suppressed `<p>...</p>` wrapping on the outer anchor line; restricted pass > 0 `scored_anchors` registration to sibling scored anchors directly preceding a `+` heading block.
