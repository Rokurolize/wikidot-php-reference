# CORRECTION-REFCORR152: Wave 48 Slot 2 live-parity fixes (#287, #288)

REFCORR152 resolves two live-verified `Raw` / native `Table` parity divergences filed from the Wave 47 differential fuzzing sweep against `sandbox-for-codex.wikidot.com` (`#287` witness `w47-s8-min-02`, `#288` witness `w47-s8-min-03`) and pins offline regression coverage across 6 corrections and 6 controls. All verification ran 100% offline (`OFFLINE_LOCK=1 WIKIDOT_LIVE_DISABLED=1`) using the saved-page live HTML recorded in the issues.

## Summary of fixes (`text-wiki/Text/Wiki/Parse/Default/Raw.php`)

- `#287`: When discarding a `@@...@@` / `@@@...@@` (or glued run 3–4 `@<...>@` with same-line closer) span whose body contains a complete `@<...>@`, also emit an empty `Raw` token when the span is bounded by native table `||` delimiters (`$inPipeCell`), matching live Wikidot's tokenized discard and `@@@@`. `Table::process()` then sees a non-empty token placeholder in the cell and preserves the empty `<td></td>` instead of collapsing `||||` into a colspan marker, while standalone discarded spans keep 0 `Raw` tokens (preserving `refcorr81`).
- `#288`: In the cross-line `@@...\n@@` branch (`substr($body, -1) === "\n" && substr_count($body, "\n") === 1 && $closeRun >= 2`), when `$run` is 2 or 3 and `$trimmed` contains a complete `@<...>@` (such as `lead@@ @@<span>lead</span>@@ p3 \n@@ @@x@@ @@`), discard the raw payload (emitting an empty `Raw` token + cross-line `\xFE\xFE` space) while still consuming up to the next-line `@@` closer instead of rendering `<span style="white-space: pre-wrap;">...</span>`.
