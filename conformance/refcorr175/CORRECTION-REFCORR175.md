# REFCORR175 — ExplicitListParser and Paragraph live-parity fixes (#377, #378, #379, #380, #381)

## Provenance

- Date: 2026-12-12
- Site: `sandbox-for-codex.wikidot.com` (Account B, AMC `list/ListPagesModule` `%%content%%`, paced ≥2.8s)
- Existing live witnesses: `w59-s3-min-01` (`#377`), `w59-s3-min-03` (`#378`), `w59-s3-min-09` (`#379`), `w59-s3-min-06` (`#380`), `w59-s3-min-10` (`#381`)
- New live variations and controls: `w60-s3-p01` through `w60-s3-p09`
- Base commit: `ebdaf32e998c0bf62959923cc1c43cef078384bd`

## Changes

- **`#377` (`Paragraph.php`, `ExplicitListParser.php`)**: In `Paragraph::runIsBlockLeadSegments()`, allow a run leading into an explicit list (`explicit_list_start`) to wrap in `<p>` when non-empty loose text appears at explicit-list depth `1` (after `explicit_item_end` and before a blank line), while preserving depth-2 `[[li]]` leads before `[[math]]`/`[[code]]` (REFCORR102). In `ExplicitListParser`, also record `scored_li_had_blank` when a scored `[[li]]` collapses an internal blank line so a preceding prose line still wraps in `<p>` (`w60-s3-p02`).
- **`#378` (`ExplicitListParser.php`)**: When `[[li]]...[[/li]]` ends with a `Math` block token followed by `\n\n` and is followed by loose literal text containing a blank line (e.g. `[[li_]]\n[[code]]...`), preserve a `\n\n` separator after `explicit_item_end` so `Paragraph` wraps `[[li_]]` in `<p>[[li_]]</p>` in both scored (`w59-s3-min-03`) and unscored (`w60-s3-p04`) explicit lists, while leaving single-newline `[[code]]`-ended items (`w60-s3-p03`) unwrapped.
- **`#379` (`ExplicitListParser.php`)**: Allow scored `[[ul_]]`/`[[ol_]]` in `finalizeExplicitListBoundaries()` to strip preceding blank lines even after a pipe-table row (`|| ... ||`), and strip trailing EOF newlines for scored pipe-led lists. This reproduces live Wikidot's exact interaction with `Table`: when an internal newline or trailing content follows (`w59-s3-min-09`, `w60-s3-p09`), `Table` consumes the list tokens glued to the `||` row; when the scored list ends at EOF with no internal newline (`w60-s3-p05`), `Table` does not match and leaves `|| c1 || c2 ||` literal above `<ul>`; unscored `[[ul]]` (`w60-s3-p06`) keeps the table and list separate.
- **`#380` (`Paragraph.php`, `ExplicitListParser.php`)**: Mid-line `prefix [[ul]]` with a blank line inside loose `[[li_]]` content wraps `prefix` in `<p>prefix</p>` (via the depth-1 explicit-list lead fix in `Paragraph.php`) and emits the EOF trailing `<br />` when the list body contains an internal blank line (`w59-s3-min-06`, `w60-s3-p07`), while keeping single-run `before [[ul]][[li]]a[[/li]][[/ul]]` without a trailing `<br />`.
- **`#381` (`ExplicitListParser.php`)**: Set `loose_tail_blank_line` on the list frame whenever `!$wrapLastStrict` (independent of `li_leading_nl`) so trailing loose text after a blank-line paragraph crossing `[[/li]]` stays bare at EOF (`w59-s3-min-10`) while still wrapping in `<p>` when content follows after a blank line (`w60-s3-p08`).
