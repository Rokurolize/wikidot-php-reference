# REFCORR270: `Anchor.php` Sibling-Anchor Edge Polish (#744-#746)

- **Date**: 2026-12-13
- **Issues**: `Rokurolize/wikidot-php-reference#744`, `#745`, `#746`
- **Live Verification**: 16/16 cases captured on `https://sandbox-for-codex.wikidot.com` (`w125-fix744-01`..`w125-fix744-16`, Account C, authenticated AMC `list/ListPagesModule` `separate=yes` `%%content%%`, `saved_source_matches=true`).

## Root Causes & Fixes (`text-wiki/Text/Wiki/Parse/Default/Anchor.php`)
1. **#744** (`rc270-01`..`04`): On follow-up sibling passes (`$pass > 0`), unclosed literal `[[a...]]` openers left inside an already-emitted `<a>` matched across an `Anchor` token boundary and stole a later sibling's `[[/a]]`. Switched the pass loop to `while (preg_match(..., $cursor))` and skipped any `$pass > 0` match whose `$body` crosses an `Anchor` token so literal unclosed openers stay literal while subsequent sibling `[[a]]...[[/a]]` pairs parse cleanly.
2. **#745** (`rc270-05`..`12`):
   - Expanded pass > 0 `scored_anchors` registration to include `----` and `> ` block boundaries in addition to `+` headings (while excluding `[[div]]`).
   - Replaced the unconditional `$pass === 0` gate on trailing-`\n` consumption with `($pass === 0 || !$inListLine)` before non-empty next-line content (`(?=[^\n])`), preserving `# ` / `* ` native list lines (`#737`) and EOF `<p>` wrapping (`#740`) while collapsing `\n` before `* Item1`, `# Item1`, and `: Term : Def` on non-list lines.
   - Included native list lines (`* ` / `# `) in the scored outer-tail block-line check so `* Item2\n[[/a]]` does not emit a spurious trailing `<br />`.
3. **#746** (`rc270-13`..`16`): Included `$matchHasSiblings` in the unscored tail-newline `<br />` check before `\n\n`, preserving `<br />` before `</p>` for single-paragraph sibling tails ending in `\n[[/a]]\n\nNext`.
