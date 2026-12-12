# REFCORR213 — Scored `[[div_]]` Leading Indented Comment & Mid-Tail `[[/div]]` Swallow Guard (#505, #507)

- **Date:** 2026-12-12
- **Base commit:** `92385f75f5a38321f8df1e8290ec67d58671c4f5`
- **Issues:** `Rokurolize/wikidot-php-reference#505`, `Rokurolize/wikidot-php-reference#507`
- **Touched PHP file:** `text-wiki/Text/Wiki/Parse/Default/Div.php`
- **Live provenance:** 12/12 cases live-verified on `sandbox-for-codex.wikidot.com` (`w88-s3-01`..`w88-s3-12`, Account C, `saved_source_matches=True`).

## Root Causes and Fixes

1. **Issue #505 (`Div::process()`):** `Comment::parse()` replaces an indented standalone `[!-- ... --]` line with an empty-rendering `Comment` token so unscored blocks preserve the blank line. Inside scored `[[div_]]`, `ltrim($content, "\r\n")` stopped at that leading `Comment` token, causing `Newline` to emit a spurious leading `<br />`. Stripping leading `Comment` tokens and their immediately following newlines in scored `[[div_]]` matches live Wikidot while preserving unscored `[[div]]` and mid-body comments.
2. **Issue #507 (`Div::_parseOnce()`):** The `$swallowsClose` guard only matched `[[/div` at the very end of the DOTALL attribute tail (`/\[\]\]\].*\[\[\/div$/is`). When a preceding inline rule (such as scored `[[span_]]` or `[[a_]]`) collapses newlines across `[[/div]]` and another `]]`-terminated tag follows (e.g., `[[/tab]]\n`), `[[/div]]` is swallowed mid-tail. Generalizing `$swallowsClose` to `/\]\].*\[\[\/div(?:\]\]|$)/is` rejects the nested opener when insufficient closers remain, matching live PCRE `(?R)` pairing.
