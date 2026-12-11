# CORRECTION-REFCORR144: Wave 44 Slot 5 live-parity fix (#261)

REFCORR144 resolves the live-verified `Table::process()` / `ExplicitListParser` divergence filed from the Wave 43 grammar-mutated multi-construct sweep against `sandbox-for-codex.wikidot.com` (`Rokurolize/wikidot-php-reference#261`, witnesses `w43-s7-min-1` through `w43-s7-min-7`) and pins offline regression coverage across the full boundary matrix and `#221` non-regression controls. All verification ran 100% offline (`OFFLINE_LOCK=1 WIKIDOT_LIVE_DISABLED=1`) using the saved-page live HTML recorded in issue `#261`.

## Summary of fix

- `#261` (`text-wiki/Text/Wiki/Parse/Default/Table.php`): Scan the leading run of `List` closer tokens (`explicit_item_end` and `explicit_list_end`) from the start of the final row's `$cell[$last]` and track the last closer type seen.
  - When only optional whitespace remains (`trim($remainder) === ''`, e.g. `w43-s7-min-7` inside `[[div]]`), preserve the leading closers as before.
  - When non-empty content remains and the leading closer run terminates with `explicit_list_end`, preserve both the leading list closers and the post-list `$remainder` (`Newline` at EOF or before `Heading`/`Horiz`/`Blockquote`, single-newline spliced prose + `explicit_raw_nl`, or blank-line `explicit_br_no_nl` + `explicit_raw_nl` + spliced prose).
  - When a following `[[li]]...[[/li]]` is swallowed mid-list after `explicit_item_end` (`#221`, `w40-s6-03`, or nested outer mid-list `[[li]]`), `$lastCloserType` is `explicit_item_end` rather than `explicit_list_end`, so the entire tail continues to be dropped verbatim.
