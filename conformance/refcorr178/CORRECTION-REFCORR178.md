# REFCORR178 — Issue #389 (`[[/div]]` followed by scored `[[ul_]]`/`[[ol_]]`)

## Summary
Live Wikidot suppresses the inter-block newline between `[[/div]]` (from either scored `[[div_]]` or unscored `[[div]]`, inside `>` blockquotes or at top level) and an immediately following scored explicit list (`[[ul_]]` or `[[ol_]]`), whereas unscored `[[ul]]`/`[[ol]]` and following plain text keep `<br />`.

## Fix
In `text-wiki/Text/Wiki/Parse/Default/Div.php` (`_parseOnce`), when a matched `[[/div]]` is immediately followed by a single newline and a scored explicit list opener (`[[ul_...]]` or `[[ol_...]]`) with a matching list closer downstream, append `"\n"` after the `Div:end` token so the inter-block separator becomes `\n\n` and `Newline` does not emit a spurious `<br />`.

## Live Provenance
Verified on `sandbox-for-codex.wikidot.com` (Account C, authenticated saved-page GET, 2026-12-12):
- Witness: `w61-s3-min-05` (`#389`)
- Variations & controls: `w62-s4-02` through `w62-s4-10`
