# REFCORR229 — ExplicitList / Table / Bibliography / Footnote Live-Parity Fixes (#590, #591, #592, #593)

- **Date:** 2026-12-13
- **Issues fixed:** `#590`, `#591`, `#592`, `#593` (`#589` cleanly deferred because its `<p>` wrapper originates in `Paragraph.php`, outside Slot 1 file ownership)
- **Touched source file:** `text-wiki/Text/Wiki/Internal/ExplicitListParser.php`
- **Live verification:** 17/17 cases live-verified on `https://sandbox-for-codex.wikidot.com` (Account A, slugs `w98-s1-01`..`w98-s1-17`, authenticated AMC `list/ListPagesModule` `%%content%%` + `saved_source_matches=True`).

## Summary of Fixes

1. **`#590` (Pipe row `||` before uppercase `[[UL_]]`/`[[OL_]]` or indented ` [[ul_]]`/` [[ol_]]`):** Absorb separator newlines (and leading indentation) before uppercase scored `[[UL_]]`/`[[OL_]]` and indented scored ` [[ul_]]`/` [[ol_]]` following a `||` pipe row so the pipe row stays literal inline at EOF and inline formatting crosses cleanly.
2. **`#591` (Pipe row `||` + scored `[[ul_]]`/`[[ol_]]` inside `[[cell]]`, before `[[bibliography]]`, or with blank-line `[[li]]`):** Allow scored `[[ul_]]`/`[[ol_]]` after a `||` pipe row to glue onto the pipe line even inside `[[cell]]` (and glue single-newline `[[/cell]]` closers onto the pipe-led line), glue `Bibliography:start` onto the pipe-led line via `#592`, and preserve the final blank line inside `[[li]]` when glued to a preceding `||` pipe row (`pipe_lead`) so `Table` terminates and drops the trailing tail exactly like live Wikidot.
3. **`#592` (Scored `[[ul_]]`/`[[ol_]]` adjacent to `[[bibliography]]`):** Absorb separator newlines between `Bibliography:end` and a following scored `[[ul_]]`/`[[ol_]]`/`[[UL_]]`/`[[OL_]]` and between a scored `[[ul_]]`/`[[ol_]]` and a following `Bibliography:start` so inline formatting crosses cleanly.
4. **`#593` (Explicit `[[ul_]]`/`[[ol_]]` and `[[ul]]`/`[[ol]]` after prose inside `[[footnote]]`):** Omit `explicit_raw_nl` before scored `[[ul_]]`/`[[ol_]]` (when `empty($info['scored_li_had_blank'])`) and omit the synthetic `\n\n` after `explicit_br_no_nl` before unscored `[[ul]]`/`[[ol]]` when inside an open `Footnoteitem`, allowing inline formatting to cross the boundary on both scored and unscored lists as observed on live Wikidot.
