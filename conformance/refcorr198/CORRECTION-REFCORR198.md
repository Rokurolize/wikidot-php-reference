# REFCORR198 — Wave 79 Slot 5 (#451)

Live-verified fix for standalone block-lead paragraph suppression across `[[math]]`, `[[code]]`, `----` (`Horiz`), and `~~~~` (`Clearfloat`) when joined to preceding prose or empty scored `[[span_]]` (`sandbox-for-codex.wikidot.com`, Account A, slugs `w79-s5-451-*`, 12/12 live-verified byte-exact against saved pages via authenticated AMC `list/ListPagesModule` `%%content%%` with random ListPages equation prefixes normalized and saved source verification, base `6d552c7a82d84fb8c149b3ee652da1c947ffc04f`).

## Fix

- **#451 (`Paragraph.php`, `Span.php`)**: In `Text_Wiki_Parse_Paragraph::runIsBlockLeadSegments()`, recognize standalone skip-listed block tokens (`math`, `code`, `clearfloat`, `horiz`, `toc`, `gallery`, `module`, `module654`) at block depth 0 whose `type` option is absent or carries a non-structural value (such as `Math`'s LaTeX environment name or `Code`'s syntax language), keeping the shared run unwrapped even when trailing text is glued after the standalone block token while preserving explicit-list `split_lead` handling at depth > 0. In `Text_Wiki_Parse_Paragraph::runIsEmptyLeadBlockLeadSegments()`, also treat `math` and `code` as standalone block openers and skip `Span(type='empty')` tokens so empty `[[span_]][[/span]]` ahead of `[[math]]` stays bare. In `Text_Wiki_Parse_Span::tokenizeEarlyScoredSpans()`, stop exempting `Horiz` from trailing-newline collapse now that `Paragraph::runIsBlockLeadSegments()` handles `Horiz` directly.

## Verification

- `conformance/refcorr198/verify_refcorr198.py`: 12/12 cases (1 correction, 8 variations, 3 controls), all 12 live-verified on `sandbox-for-codex.wikidot.com` with Account A.
