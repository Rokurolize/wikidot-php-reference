# REFCORR285: ExprEvaluator unary null propagation and non-numeric falsy divisors (#807)

## Summary
- **Issue**: [#807](https://github.com/Rokurolize/wikidot-php-reference/issues/807)
- **Modified file**: `text-wiki/Text/Wiki/Internal/ExprEvaluator.php`
- **Live verification**: 16/16 cases captured on `https://sandbox-for-codex.wikidot.com` (`w144-fix807-01`..`w144-fix807-16`, Account C, `list/ListPagesModule` `separate="yes"` `%%content%%`, `saved_source_matches=True`).

## Root Cause & Fix
In `Text_Wiki_Internal_ExprEvaluator::evalRpn()`:
1. **Unary operators (`!`, `+`, `-`) on `null`/`NULL`**: Live Wikidot propagates `null` through unary operators (rendering empty string in `[[#expr ...]]` and evaluating falsy in `[[#ifexpr ...]]`), while `!false` -> `1`, `!true` -> `0`, `+false` -> `0`, `-true` -> `-1`. Previously, `evalRpn()` coerced `null` to `0` (`+$a`, `-$a`) or `1` (`$a ? 0 : 1`).
2. **Non-numeric falsy divisors (`null`, `false`) for `/` and `%`**: Live Wikidot only raises `run-time error: division by zero` / `rest-division by zero` for numeric zero (`0`, `0.0`); dividing or taking modulo by `null` or `false` returns `false`.
