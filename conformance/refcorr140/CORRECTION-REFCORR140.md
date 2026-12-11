# CORRECTION-REFCORR140: Wave 43 Slot 5 live-parity fix (#250)

REFCORR140 resolves the live-verified `Raw` `@<...>@` vs `@@...@@` precedence divergence filed from the Wave 42 production-page parity sweep against `sandbox-for-codex.wikidot.com` (`Rokurolize/wikidot-php-reference#250`, witnesses `w42-s9-min-raw-1` and `w42-s9-min-raw-2`) and pins offline regression coverage across the full boundary matrix and nonregression controls. All verification ran 100% offline (`OFFLINE_LOCK=1 WIKIDOT_LIVE_DISABLED=1`) using the saved-page live HTML recorded in issue `#250`.

## Summary of fix

- `#250` (`text-wiki/Text/Wiki/Parse/Default/Raw.php`): Remove the `ordinaryDoubleRawCloserExists()` suppression guard on glued angle-raw openers (`completeAngleRawAt($src, $n, $j - 1)`) so `@<...>@` resolves before `@@...@@` for all `@`-run lengths, including `$run === 2` (`@@<span>x</span>@@`, `@@<a>@@`, `@@<a>@ b@@`, `@@<a&amp;b>@@`) and `$run === 3` even when a later `@@` exists on the same line.
- For `$run === 3` and `$run === 4`, the preceding `$run - 1` `@` bytes (`@@` or `@@@`) form a double-at opener; when a closing `@@` follows the completed `@<...>@` on the same line (e.g. `@@@<a>@@@`, `@@@<a>@ b@@`, `@@@@<a>@@@`), the enclosing double-at span containing the angle raw is discarded (emitting an empty Raw token when following a non-empty line, matching REFCORR85/90/97/98). Otherwise the preceding `$run - 1` bytes remain literal `@` residue before the angle Raw span.

## Reconciled Superseded Verifiers

Historical captures and provenance records in earlier rounds remain untouched. The following verifier received a non-destructive reconcile addendum for two synthetic scope controls superseded by live `#250`:

- `conformance/refcorr81/verify_refcorr81.py` (`SUPERSEDED_REFCORR140` addendum for synthetic scope controls `control-valid-run2-overlap` (`@@<<>>@@`) and `control-valid-run3-overlap` (`@@@<<>>@@`), plus updated angle-raw token assertion for `control-valid-run2-overlap`, while preserving frozen `captures.json`, `expected.json`, `cases.jsonl`, `before-render.jsonl`, and `after-render.jsonl`).
