# REFCORR284 — ExplicitListParser Live-Parity Fixes (#803–#805)

Live-verified on Account A (`https://sandbox-for-codex.wikidot.com`, slugs `w143-fix803-01`..`w143-fix803-16`, `saved_source_matches=true`, authenticated AMC `list/ListPagesModule` `separate="yes"` `%%content%%`).

## Fixes

- **#803**: `ExplicitListParser::hasTrailingBlankLineAfterLiClose()` now scans forward across real list tags (sibling `[[li]]` items, nested lists, and `[[/ul]]`/`[[/ol]]`/`[[/li]]` closer chains — excluding loose tail text handled by `hasLooseTailBlankLineAfterLiClose()`) to detect the first following blank line + non-whitespace block while preserving pipe-table (`||`) and synthetic `Footnoteitem:end` exclusions after list close.
- **#804**: `ExplicitListParser` `$preserveScoredNoLiBlank` now treats closing container tokens (`Div:end`, `Note:end`, `Collapsible:end`, `Divalign:end`, `Footnoteitem:end`) after `[[/ul]]`/`[[/ol]]` as `$isBreakBlock = true`, preventing spurious `<p>` wrapping of loose tail text in scored `no_li_root` lists immediately preceding a container close while preserving `<p>` wrapping when another block follows inside the container.
- **#805**: `ExplicitListParser` `$crossedDivEmitClose` now suppresses `</li>` for scored `[[ul_]]`/`[[ol_]]` lists (in addition to `in_scored_div`) when loose tail text follows `[[/li]]`, preventing Stage 2 libtidy from emitting a spurious `<ul><li style="list-style: none">tail</li></ul>`.
