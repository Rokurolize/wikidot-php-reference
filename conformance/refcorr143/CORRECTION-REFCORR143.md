# CORRECTION-REFCORR143: Wave 44 Slot 4 live-parity fixes (#258, #259, #260)

REFCORR143 resolves three live-verified `ExplicitListParser` scored `[[ul_]]`/`[[ol_]]` boundary and interior/nested-list divergences filed from the Wave 43 sandbox verification sweep against `sandbox-for-codex.wikidot.com` (`Rokurolize/wikidot-php-reference#258` witness `w43-s6-24`, `#259` witness `w43-s6-25`, `#260` witness `w43-s6-26`) and pins offline regression coverage across corrections and unscored nonregression controls. All verification ran 100% offline (`OFFLINE_LOCK=1 WIKIDOT_LIVE_DISABLED=1`) using the saved-page live HTML recorded in issues `#258`, `#259`, and `#260`.

## Summary of fixes (`text-wiki/Text/Wiki/Internal/ExplicitListParser.php`)

- `#258`: Gate `explicit_br_no_nl` (`<br />`) injection in `finalizeExplicitListBoundaries()` on `!$scored` for both adjacent explicit lists across `\n\n` and blank-line-separated trailing prose, keeping only the newline separator (`trail => "\n"`) when `$scored` is true.
- `#259`: When a single-newline-preceded prose line leads into a root scored `[[ul_]]`/`[[ol_]]`, skip `explicit_br_no_nl` + `\n\n` injection, replace the preceding `\n` with `explicit_raw_nl`, and mark `explicit_list_end` with `no_li_root => true` so `Paragraph` leaves the preceding prose bare without `<p>` or `<br />`.
- `#260`: Propagate the enclosing list's `$scored` flag into `formatLiChunk()` so blank-line-separated prose segments inside `[[li]]` of a scored `[[ul_]]`/`[[ol_]]` join directly without `<p>` wrapping; and pass the nested list's `$scored` flag into `processBeforeNestedList()` so a single trailing `\n` before a nested scored `[[ul_]]`/`[[ol_]]` inside `[[li]]` is stripped rather than converted to a spurious `<br />`.
