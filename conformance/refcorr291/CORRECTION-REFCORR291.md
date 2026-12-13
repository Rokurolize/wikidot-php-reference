# REFCORR291: ExprEvaluator empty comma stack-underflow (#836) and Tableadv nested extra closers (#837, #838)

## Summary
- **Issues**: [#836](https://github.com/Rokurolize/wikidot-php-reference/issues/836), [#837](https://github.com/Rokurolize/wikidot-php-reference/issues/837), [#838](https://github.com/Rokurolize/wikidot-php-reference/issues/838)
- **Modified files**:
  - `text-wiki/Text/Wiki/Internal/ExprEvaluator.php`
  - `text-wiki/Text/Wiki/Parse/Default/Tableadv.php`
  - `conformance/refcorr91/verify_refcorr91.py` & `conformance/refcorr91/CORRECTION-REFCORR91.md` (REFCORR291 supersession addendum for unverified variation `var-2339-max-trailing-comma`)
- **Live verification**: 15/15 cases captured on `https://sandbox-for-codex.wikidot.com` (`w159-rc291-01`..`w159-rc291-15`, Account C, `list/ListPagesModule` `separate="yes"` `%%content%%`, `saved_source_matches=True`).

## Root Causes & Fixes
1. **`#836` (`ExprEvaluator::toRpn()` & `evalRpn()`)**: Stop pushing synthetic `0.0` for empty comma slots in `toRpn()` and let `evalRpn()` pop `$argc` arguments directly via `array_pop($stack)` (yielding `null` on stack underflow or consuming a preceding operand on live). This matches live Wikidot on `max(0 * -1,) -> 0`, `min(0 * -1,) -> 0`, `max(-5,) -> -5`, and `1 + max(0 * -1,) -> run-time error: too few parameters for operator "+" (2 -> 1)`.
2. **`#837` (`Tableadv::extendCrossedTableClosers()`)**: Allow `extendCrossedTableClosers()` to continue past a rejected nested `[[table]]` when a subsequent `[[/table]]` closes a trailing `[[/cell]]\s*[[/row]]\s*[[/table]]`, so the outer table parses and foster-parents the trailing closers before `<table>`.
3. **`#838` (`Tableadv::maskParsedNestedTables()`)**: Expose only the first stray `[[/cell]]`/`[[/hcell]]` before each inner `rowEnd` token and strip any leading newline immediately following it before a second stray closer, eliminating the spurious `<br />` before foster-parented `[[/cell]]`.
