# CORRECTION-REFCORR149: Wave 45 Slot 6 live-parity fix (#272)

REFCORR149 resolves the live-verified `ExplicitListParser` crossed `[[note]]` + scored `[[ul_]]`/`[[ol_]]` with literal `[[li_]]` trailing-space divergence filed from the Wave 44 sandbox verification sweep against `sandbox-for-codex.wikidot.com` (`Rokurolize/wikidot-php-reference#272`, minimal witness `w44-s6-min-06`, also seen in `w44-s6-24`) and pins offline regression coverage across corrections and controls. All verification ran 100% offline (`OFFLINE_LOCK=1 WIKIDOT_LIVE_DISABLED=1`) using the saved-page live HTML recorded in issue `#272`.

## Summary of fix (`text-wiki/Text/Wiki/Internal/ExplicitListParser.php`)

- `#272`: Gate `explicit_list_end` `"trail" => "\n"` on `!$opener['scored']` in the root `no_li_root` branch and on `!$scored` in the `finalizeExplicitListBoundaries()` single-newline-plus-prose branch. When an outer `[[note]]` is closed early inside a scored `[[ul_]]`/`[[ol_]]` containing a literal `[[li_]]`, Tidy drops the stray `</ul>`/`</ol>` closer; suppressing the `"\n"` trail on scored lists prevents Tidy from collapsing `[[/li]]\n[[/note]]` into a spurious space (`[[/li]] [[/note]]`), matching live Wikidot's `[[/li]][[/note]]` while leaving normal and unscored explicit-list rendering unchanged.
