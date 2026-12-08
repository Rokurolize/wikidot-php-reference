# REFCORR89 — Live-Wikidot parity for `Expr`/`Ifexpr` (#2213, I1–I4), `Iftags` `#if` false branch (#2280), and `Tableadv` `[[hcell]]` attrs (#2297)

## Provenance

Zero live Wikidot network calls were made in this round (`live_access_in_this_round: false`). All corrections are grounded in 7 frozen saved-page captures on `sandbox-for-codex.wikidot.com` (Account A, left in place):

- **F10 (`#2213`, 18 expr cases):** `https://sandbox-for-codex.wikidot.com/ftml-f10-expr-date-20261208-041151-86be5531` (rev `0` / `1548873797`).
- **H9 (`#2297`, `tbl-adv-hcell-attrs`):** `https://sandbox-for-codex.wikidot.com/ftml-batch-verify-20261208-045320-22f804c2` (rev `0` / `1548874147`).
- **H10 (`#2280`, `pre-if-false-3pipes`):** `https://sandbox-for-codex.wikidot.com/ftml-batch-verify-20261208-045303-f145e468` (rev `0` / `1548874146`).
- **I1 (Syntax/Pipes/Whitespace/Comments, 40 cases):** `https://sandbox-for-codex.wikidot.com/ftml-batch-verify-20261208-050052-b505300d` (rev `0` / `1548874213`).
- **I2 (Operators/Precedence/Logical/Power, 40 cases):** `https://sandbox-for-codex.wikidot.com/ftml-batch-verify-20261208-050126-a9b1c39b` (rev `0` / `1548874217`).
- **I3 (Functions/Constants/Truthiness/INF, 40 cases):** `https://sandbox-for-codex.wikidot.com/ftml-batch-verify-20261208-050117-17987c7e` (rev `0` / `1548874215`).
- **I4 (Errors/Nesting/Pass Order, 39 non-null cases):** `https://sandbox-for-codex.wikidot.com/ftml-batch-verify-20261208-050141-c7c42a6d` (rev `0` / `1548874219`).

## Corrections applied

1. **Full live-Wikidot parity overhaul of `Expr.php` & `Ifexpr.php` (`#2213` + I1–I4)** — `text-wiki/Text/Wiki/Parse/Default/Expr.php`, `text-wiki/Text/Wiki/Parse/Default/Ifexpr.php`, `text-wiki/Text/Wiki/Parse/Default/Iftags.php`:
   - Replaced the ad-hoc recursive-descent evaluator with Wikidot's PHP shunting-yard / RPN evaluator (`evalMath`):
     - Space/tab-only tokenizer whitespace (newlines, VT, FF emit `syntax error near \`...\`` with 10-char slice).
     - Decimal literals with leading or trailing dot (`.5`, `5.`), no scientific/hex/underscore suffixes.
     - Full operator precedence: `||` < `&&` < `==`, `!=`, `<`, `>`, `<=`, `>=` (preserving PHP bool values so `1 < 2 < 3` is `false` and `(1 < 2) + 1` is `2`) < `+`, `-` < `*`, `/`, `%` < right-associative `^` < unary `+`, `-`, `!` (binding tighter than `^` so `-2^2 == 4`).
     - Implicit multiplication before `(` (`2(3)`, `(2)(3)`).
     - Case-sensitive functions `abs`, `min`, `max` (parentheses required; `ABS(-5)` emits `run-time error: undefined function "ABS"`, superseding `#2026`) and constants `true`, `false`, `PI`.
     - Float overflow emits `INF` (`10^400`); exact `run-time error:` (`division by zero`, `too few parameters for operator`, `too many values in the stack`, `undefined constant`, `undefined function`) and `parser error:` (`incorrect nesting of \`(\` and \`)\``, `unexpected token \`)\``) diagnostics.
   - Unified single-pass non-recursive left-to-right `[[#if ...]]` / `[[#ifexpr ...]]` / `[[#expr ...]]` expansion in `Iftags::evalHashIf()` before `Comment`:
     - Consumes a single `[ \t]` opener separator (`[[#ifexpr | T | F]]` vs `[[#ifexpr  | yes | no]]`), matches up to the first `]]`, rejects wrong-case `#IFEXPR`/`#IfExpr` as empty string, splits greedily left-to-right on `[ \t]\|[ \t]` taking only `parts[1]`/`parts[2]` (leaving `1 | | b` as `| b`), and trims trailing `[ \t]` before `]]` while preserving extra leading/trailing spaces inside branches.
     - `Expr::parse()` and `Ifexpr::parse()` are no-ops when unified expansion has already run in `Iftags`.

2. **`[[hcell]]` safe-attribute allowlist (`#2297`)** — `text-wiki/Text/Wiki/Parse/Default/Tableadv.php`:
   - Removed `'headers'` and `'scope'` from `$safeAttrs` (`'abbr'` was already absent), matching live Wikidot (`<th id="u-hid" class="hc" colspan="2" rowspan="1">H</th>`).

3. **`[[#if 0 | a | b | c]]` false-branch slice (`#2280`)** — `text-wiki/Text/Wiki/Parse/Default/Iftags.php`:
   - Slices `$whenFalse` as `parts[2]` (between the second and third ` | ` separators) rather than from `$lastSep + 1`, so `[[#if 0 | a | b | c]]` renders `<p>b</p>`.

## Reconciled older verifiers

Zero older verifiers required reconciliation; all 63 pre-existing verifiers (including `refcorr85` and `refcorr88`) continue to pass unmodified.

## Validation

- `php -l` passed with zero syntax errors on all 4 modified PHP files.
- `python3 conformance/refcorr89/verify_refcorr89.py`: PASS (123 live-backed corrections, 3 mechanism variations, 56 nonregression controls, 4/4 `snapshot-111` before-copies).
- Full verifier sweep (`python3 /home/roku/.local/state/wikijump/muse-bhl/php-refcorr85-prep/run_verifier_sweep.py /home/roku/src/Rokurolize/wikidot-php-reference /tmp/refcorr89-sweep 360`): 64/64 PASS (PHP 8.6.0, Python 3.15.2, libtidy 5.8.0).
