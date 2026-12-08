# REFCORR92 — Live-Wikidot parity for K3 `#if` and `#expr` edge gaps (#2347, #2348)

## Provenance

Zero live Wikidot network calls were made in this round (`live_access_in_this_round: false`). All 5 live-backed corrections and 5 nonregression controls are grounded in the frozen K3 saved-page capture on `sandbox-for-codex.wikidot.com` (left in place):

- **K3 (`#2347`, `#2348`):** `https://sandbox-for-codex.wikidot.com/ftml-k3-ifexpr-edge-20261208-081641-09dea41c` (rev `0` / `revision_id` `1548875902`, `page_id` `1470235714`).

## Corrections applied

1. **`#2347` (`text-wiki/Text/Wiki/Parse/Default/Iftags.php`)**: Always return `''` when `[[#if ...]]` has no ` | ` branch separator (`count($parts) === 1`), instead of falling back to `$m[0]` for non-`0`/`1` conditions. On live Wikidot, `[[#if ...]]` closes at the first `]]` and evaluates to `""` whenever no ` | ` separator is present, so `[[#if [[$x$]] | Y | N]]` renders `<p>| Y | N]]</p>`, `[[#if [[table]]... | Y | N]]` renders `<p>[[row]][[cell]]a|b[<a href="/cell]][[/row]][[/table]]">| Y | N</a>]</p>`, `[[#if [[collapsible ...]]a|b[[/collapsible]] | Y | N]]` renders `<p>a|b[<a href="/collapsible]]">| Y | N</a>]</p>`, and `[[#if [[$x$]]` renders `""`.
2. **`#2348` Case 2 (`text-wiki/Text/Wiki/Parse/Default/Iftags.php`, `text-wiki/Text/Wiki/Parse/Default/Expr.php`)**: Trim trailing `\n` and `\r` alongside spaces and tabs before `]]` (`rtrim($interior, " \t\n\r")`) before evaluating `[[#expr ...]]`, while keeping internal newlines as tokenizer syntax errors. Matches live Wikidot for `[[#expr _\n]]` (`<p>run-time error: undefined constant &quot;_&quot;</p>`), `[[#expr 1 + 2\n]]` (`<p>3</p>`), and `[[#expr \n]]` (`""`), while preserving `syntax error near \`\n+ 2\`` for internal newlines (`[[#expr 1\n+ 2]]`, `[[#expr 1 _\n+ 2]]`).

## Reconciled older verifiers

Zero older verifiers required reconciliation; all 66 pre-existing verifiers continue to pass unmodified.

## Validation

- `php -l` passed with zero syntax errors on both modified PHP files (`Iftags.php`, `Expr.php`).
- `python3 conformance/refcorr92/verify_refcorr92.py`: PASS (5 live-backed corrections, 4 mechanism variations, 5 nonregression controls, 2/2 `snapshot-114` before-copies).
- Full verifier sweep (`python3 /home/roku/.local/state/wikijump/muse-bhl/php-refcorr85-prep/run_verifier_sweep.py /home/roku/src/Rokurolize/wikidot-php-reference /tmp/refcorr92-sweep-final 360`): 67/67 PASS.
