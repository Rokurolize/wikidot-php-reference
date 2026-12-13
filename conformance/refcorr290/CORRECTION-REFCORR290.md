# REFCORR290: ExprEvaluator null/neg-zero/func-mul and Tableadv nested extra closer (#831, #832, #833, #834)

## Summary
- **Issues**: [#831](https://github.com/Rokurolize/wikidot-php-reference/issues/831), [#832](https://github.com/Rokurolize/wikidot-php-reference/issues/832), [#833](https://github.com/Rokurolize/wikidot-php-reference/issues/833), [#834](https://github.com/Rokurolize/wikidot-php-reference/issues/834)
- **Modified files**:
  - `text-wiki/Text/Wiki/Internal/ExprEvaluator.php`
  - `text-wiki/Text/Wiki/Parse/Default/Tableadv.php`
- **Live verification**: 18/18 cases captured on `https://sandbox-for-codex.wikidot.com` (`w157-fix831-01`..`w157-fix831-18`, Account C, `list/ListPagesModule` `separate="yes"` `%%content%%`, `saved_source_matches=True`).

## Root Causes & Fixes
1. **`#831` (`ExprEvaluator::evalRpn()`)**: Match the `null` constant case-insensitively (`strtolower($name) === 'null'`) so mixed-case forms (`Null`, `nUlL`, `NuLl`) evaluate to `null` while `true`, `false`, and `PI` remain case-sensitive.
2. **`#832` (`ExprEvaluator::evaluate()` & `evalRpn()`)**: Compute unary `+`/`-` as `0 + $a` / `0 - $a` (so `-0`, `-0.0`, `+(0 * -1)`, and `-(0 * -1)` yield `+0.0` → `0`) and remove the unconditional `$val == 0.0` clamp in `evaluate()` so IEEE-754 `-0.0` from multiplication/division (`0 * -1`, `-1 * 0`, `0 / -1`, `-1 / (10^309)`) formats as `-0`.
3. **`#833` (`ExprEvaluator::toRpn()`)**: Stop inserting an implicit `*` between `)` and function calls so `(2)abs(-3)` and `(2)min(1,2)` produce `run-time error: too many values in the stack` (matching `(2)PI` while keeping `2(3)`, `(2)(3)`, and `(2)3`).
4. **`#834` (`Tableadv::maskParsedNestedTables()`)**: Leave stray `[[/cell]]`/`[[/hcell]]` closers directly preceding an inner `rowEnd` token unmasked so an enclosing `[[cell]]` pairs with them at their real token-stream position (including `[[/hcell]]` converting the outer cell to `<th>` and leaving the trailing outer `[[/cell]]` literal), while preserving REFCORR123 `#179` foster-parenting on top-level tables.
