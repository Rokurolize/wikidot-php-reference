# REFCORR256: ExplicitListParser Live-Parity Fixes (#693-#696)

## Summary
Fixes four `Text_Wiki_Internal_ExplicitListParser` live-parity issues discovered during post-#691 second-order white-box fuzzing:

- **#693**: In `formatLiChunk()`, when `$insideSpanOnly && $scored && $idx === $lastIdx && !$preserveLastBlank`, only emit `<br />\n<br />` when `$idx === 0` (skipping it when `$idx > 0` because a prior blank-line segment already emitted `<p>...</p>`).
- **#694**: In `processBeforeNestedList()`, when `!$inLi && $childScored` and `$chunk` ends in `Divalign:start` followed by `\n{2,}`, preserve the double newline instead of stripping one `\n` (which previously turned `\n\n` into a single `\n` rendered as `<br />`).
- **#695**: In `postprocess()`, allow separate-line non-pipe prose inside `[[cell]]`/`[[hcell]]` before scored `[[ul_]]`/`[[ol_]]` to join with `explicit_raw_nl` (removing the `$cellSameLineMatch || $cellListHasPara` gate while keeping `!$prevLineHasPipe` for `#591` pipe-table controls). Also adds a non-destructive REFCORR256 superseding addendum in `conformance/refcorr155/verify_refcorr155.py` for its synthetic unverified control `ctrl-i295-valid-table-cell-scored-ul_`.
- **#696**: In `isInsideOpenTableCell()`, return `false` when `[[/cell]]`/`[[/hcell]]` is followed by stray non-whitespace text with no subsequent `[[cell]]`/`[[hcell]]` before `[[/row]]` (matching `Tableadv` rejecting the invalid row), and reuse `isInsideOpenTableCell()` in both `postprocess()` (`$insideCell`) and `isMatchedTableadvCloser()` (`cell`/`hcell`).

## Verification
- All 16 cases (`w113-rc256-01`..`w113-rc256-16`) were live-captured on `https://sandbox-for-codex.wikidot.com` (Account B) via authenticated AMC `list/ListPagesModule` (`separate="yes"`, `%%content%%`) with `saved_source_matches=True` verified via `edit/PageEditModule` (`mode="page"`).
- Offline verifier: `python3 conformance/refcorr256/verify_refcorr256.py` (`16/16 PASS`).
