# REFCORR262: `TokenTraits::isStartType()` `'start-notoc'` live-parity fix (#716)

## Scope

This round resolves live-backed divergence #716 discovered by Wave 117 Fuzzer #121 against `origin/main` (`ff114f73e5da53888ac6c5fdb3d5a555efb95bdc`), verified with 12 saved-page captures (`w117-fix716-01`..`w117-fix716-12`, Account C, `saved_source_matches=True`, authenticated AMC `list/ListPagesModule` with `separate="yes"` and `%%content%%`).

## Fix

- **#716 (`text-wiki/Text/Wiki/Internal/TokenTraits.php`)**: Extended `Text_Wiki_Internal_TokenTraits::isStartType()` to recognize `start-*` token types (`substr($type, 0, 6) === 'start-'`), matching `isStandaloneOrStartType()`. `Heading` emits `type => 'start-notoc'` for unnumbered headings (`+*`, `++*`, `+++*`), which previously caused `Paragraph::runIsBlockLeadSegments()` (and `ExplicitListParser` opener tracking) to miss the block opener and wrap a preceding `prose _\n` break lead in a spurious `<p>...</p>` instead of leaving it bare like numbered `+` headings and live Wikidot.
