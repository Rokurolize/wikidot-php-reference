# REFCORR91 — Live-Wikidot parity across J5 & J7 issues (#2338, #2339, #2342, #2343)

## Provenance

Zero live Wikidot network calls were made in this round (`live_access_in_this_round: false`). All 13 live-backed corrections and 9 nonregression controls are grounded in 2 frozen saved-page captures on `sandbox-for-codex.wikidot.com` (left in place):

- **J7 (`#2338`, `#2339`, `#2342`):** `https://sandbox-for-codex.wikidot.com/ftml-batch-verify-20261208-071256-b211f5c9` (rev `0` / `revision_id` `1548875410`, `page_id` `1470235483`).
- **J5 (`#2343`):** `https://sandbox-for-codex.wikidot.com/ftml-batch-verify-20261208-071307-14ecdd9e` (rev `0` / `revision_id` `1548875412`, `page_id` `1470235485`).

## Corrections applied

1. **`#2338` (`text-wiki/Text/Wiki/Parse/Default/Iftags.php`)**: Made `[[#if]]` false-literal checking case-sensitive (`$semantic !== 'false'` instead of `strcasecmp($semantic, 'false') !== 0`), so uppercase `FALSE` is truthy just like uppercase `NULL` while lowercase `false` and `null` remain falsy.
2. **`#2339` (`text-wiki/Text/Wiki/Parse/Default/Expr.php`)**: Handled trailing and empty comma argument slots in `toRpn()` by pushing `0.0` when `)` follows `,` or when `,` follows `(` or `,`, so `min(1,)` evaluates `min(1, 0) == 0` on live Wikidot while `min()` still reports too few arguments.
3. **`#2342` (`text-wiki/Text/Wiki/Parse/Default/Expr.php`, shared with `Ifexpr.php`)**: Corrected all 10 live J7 expression behaviors:
   - `j7-01` / `j7-04` / `j7-05`: Enforced `min`/`max` minimum arity of 2 and `abs` exact arity of 1, with live's exact diagnostic wording (`too few arguments for function "<name>"(expected -> got)` and `too many arguments for function "abs"(1 -> got)`, no space before `(`).
   - `j7-06` / `j7-12`: Normalized `-0.0` to `'0'`, handled `NAN` cleanly as `'NAN'`, and formatted finite floats with `precision = 12` (`1/3` -> `0.333333333333`, `PI` -> `3.14159265359`, `1/1000000000000` -> `1.0E-12`, `10^20` -> `1.0E+20`).
   - `j7-09` / `j7-10`: Switched `%` from `fmod()` to integer truncation `(int) $a % (int) $b` (`5.5 % 2` -> `1`) with exact zero-divisor diagnostic `run-time error: rest-division by zero`.
   - `j7-13`: Changed unary `!` to return `1`/`0` (`!0` -> `1`) while preserving boolean comparison results (`true`/`false`).
   - `j7-14` / `j7-15`: Added `null` and `NULL` constants evaluating to PHP `null` (`[[#expr null]]` -> empty string, `null == 0` -> `true`, `null + 1` -> `1`, `[[#ifexpr null | YES | NO]]` and `[[#ifexpr NULL | YES | NO]]` -> `NO`).
   - `j7-17`: Added implicit multiplication after `)` before numeric, constant, function, or `(` tokens (`(2)3` -> `6`).
4. **`#2343` (`text-wiki/Text/Wiki/Parse/Default/Paragraph.php`)**: Wrapped a `Divalign` end-token paragraph run that also carries a closing `Span` token (`</div><br /></span>`) in `<p>...</p>` instead of skipping it, so `purifyRecoveredHtml` (libtidy) preserves the trailing empty `<p><span id="u-..." ...></span></p>` inside the alignment `<div>` for `id`-bearing spans while dropping it for unattributed spans.

## Reconciled older verifiers

Zero older verifiers required reconciliation; all 65 pre-existing verifiers continue to pass unmodified.

## Validation

- `php -l` passed with zero syntax errors on all 3 modified PHP files (`Iftags.php`, `Expr.php`, `Paragraph.php`).
- `python3 conformance/refcorr91/verify_refcorr91.py`: PASS (13 live-backed corrections, 5 mechanism variations, 9 nonregression controls, 3/3 `snapshot-113` before-copies).
- Full verifier sweep (`python3 /home/roku/.local/state/wikijump/muse-bhl/php-refcorr85-prep/run_verifier_sweep.py /home/roku/src/Rokurolize/wikidot-php-reference /tmp/refcorr91-sweep-final 360`): 66/66 PASS (PHP 8.6.0, Python 3.15.2, libtidy 5.8.0).

## Addendum (REFCORR102)

Mechanism variation `var-2342-expr-rparen-const` (`[[#expr (2)PI]]`, originally an unverified harness variation) was subsequently superseded by saved-page live evidence in `Rokurolize/wikidot-php-reference#130` (`https://sandbox-for-codex.wikidot.com/ad7-preproc-20261208-224833-d06a6b09`, rev 0 / `revision_id=1548887079`) and fixed in `conformance/refcorr102/`: live Wikidot does not insert implicit `*` between `)` and constants, so `(2)PI` yields `<p>run-time error: too many values in the stack</p>` (while `(2)3` still yields `<p>6</p>`). Historical `expected.json`, `before-render.jsonl`, and `after-render.jsonl` remain untouched as provenance; `verify_refcorr91.py` verifies `var-2342-expr-rparen-const` against the REFCORR102 expectation.

## Addendum (REFCORR291)

Mechanism variation `var-2339-max-trailing-comma` (`[[#expr max(-5,)]]`, originally an unverified harness variation) was subsequently superseded by saved-page live evidence in `Rokurolize/wikidot-php-reference#836` (`https://sandbox-for-codex.wikidot.com/w159-rc291-03`, `conformance/refcorr291/`): live Wikidot does not push synthetic `0.0` for empty comma slots and instead pops `null` on stack underflow, so `max(-5,)` evaluates `max([null, -5.0])` → `<p>-5</p>`. Historical `expected.json`, `before-render.jsonl`, and `after-render.jsonl` remain untouched as provenance; `verify_refcorr91.py` verifies `var-2339-max-trailing-comma` against the REFCORR291 expectation.
