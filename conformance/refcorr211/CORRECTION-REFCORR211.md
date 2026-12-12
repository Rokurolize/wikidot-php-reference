# REFCORR211 — ExplicitList, Footnote, Footnoteblock, Strikethrough, and Tableadv Parity (#499, #500, #501, #502, #503)

Live-verified against `sandbox-for-codex.wikidot.com` (Account A, slugs `w88-s1-01` through `w88-s1-18`, authenticated AMC `list/ListPagesModule` `%%content%%` + `viewsource/ViewSourceModule`, `saved_source_matches=True` on all 18/18 cases) from `origin/main` (`92385f75f5a38321f8df1e8290ec67d58671c4f5`).

## Summary of Fixes

1. **#499 (`Footnoteblock.php`, `ExplicitListParser.php`)**: Skip inserting `Footnoteitem` `parabreak` tokens on blank lines inside a closed explicit list (`[[ul]]`/`[[ul_]]`/`[[ol]]`/`[[ol_]]`) or immediately after a closed scored explicit list (`[[/ul]]`/`[[/ol]]`), ignore `Footnoteblock`'s synthetic trailing `"\n\n" . Footnoteitem:end` in `hasTrailingBlankLineAfterLiClose()`, and preserve the final blank line inside scored `[[li]]` when authored trailing content follows `[[/ul]]`/`[[/ol]]` inside a footnote.
2. **#500 (`Footnoteblock.php`, `ExplicitListParser.php`)**: Preserve trailing horizontal whitespace on BOF empty `[[footnoteblock]]` lines (except when followed by a scored `[[ul_]]`/`[[ol_]]`), and emit a bare `<br />` (no `<p><br /></p>`) when a whitespace-only BOF line precedes an unscored `[[ul]]`/`[[ol]]`.
3. **#501 (`ExplicitListParser.php`)**: Recognize `Footnote` and `Bibcite` tokens in `$prevLineEndsInline` so scored `[[ul_]]`/`[[ol_]]` joins a preceding line ending with `[[footnote]]...[[/footnote]]` or `((bibcite ...))` without emitting a spurious `<br />`.
4. **#502 (`ExplicitListParser.php`)**: Tag `explicit_empty` with `blank_sep => true` when consuming blank line(s) after a stray `[[/li]]` inside an open explicit list so `Strikethrough` cannot match `--...--` across the collapsed blank line.
5. **#503 (`ExplicitListParser.php`)**: Detect open `[[cell]]`/`[[hcell]]` containers (with matching closers ahead) via `isInsideOpenTableCell()` and include them in `in_container`, preserving `<p>` paragraph wrapping on blank lines inside `[[ul]]`/`[[ul_]]`/`[[ol]]`/`[[ol_]]` nested in `[[table]]` cells.
