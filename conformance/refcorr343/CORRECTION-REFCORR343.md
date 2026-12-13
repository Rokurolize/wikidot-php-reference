# REFCORR343 — OOD Adversarial Live Certification Fixes (5 Design-Intent Gaps + 6 Live Controls)

All 11 cases (`refcorr343-01`..`refcorr343-11`, live slugs `gem-ood2-01`..`gem-ood2-11` on `https://sandbox-for-codex.wikidot.com`) are live-captured `#page-content` renders with `saved_source_matches: true` (exact Stage-2 byte-for-byte match, zero normalization weakening).

## Issues Fixed

1. **`refcorr343-04` (`ExplicitListParser.php` + `Deflist.php`)**: `ExplicitListParser` eagerly appended a synthetic EOF `Newline` token after `explicit_list_end` before `Deflist` ran. On live Wikidot, `Deflist` runs before `Newline` and consumes the trailing newline after `</ul>`, so no `<br />` is emitted at EOF when a `: ` deflist line absorbs `[[/ul]]`. Tagging the synthetic EOF `Newline` (`explist_eof => true`) and stripping it when `Deflist` absorbs `explicit_list_end` eliminates the spurious trailing `<br />`.
2. **`refcorr343-05` (`Tableadv.php`)**: In the consecutive `[[table]]` opener seam loop, when `$trimmedBody` contained no inner `[[/table]]` (only a single outer closer at the end), `_scanTableadv($trimmedBody)` returned unchanged and `rejectOuterOrFallback` parsed the wrong opener and dropped the inner `[[table class="t"]]` attributes. Scanning `$trimmedBody . $closer` when `stripos($trimmedBody, '[[/table]]') === false` preserves all demoted leading openers and parses the innermost attributed table cleanly.
3. **`refcorr343-07` (`ExplicitListParser.php`)**: Live capture `gem-ood2-07` (`[[div]]\n[[ul]]\n+ H\n: a : b\n[[/ul]]\n[[/div]]`) proved that `+ H\n: a : b` inside an unwrapped `[[ul]]` forms `<dl><dt>a</dt><dd>b</dd></dl>`, refuting the non-live offline `Heading` generalization added to `neutralizeBlockBoundaryDeflistSeparator()` in `#1021`. `Heading` is removed from `neutralizeBlockBoundaryDeflistSeparator()` and the unverified offline guess `refcorr342-13` (`saved_source_matches: false`) is updated accordingly.
4. **`refcorr343-10` (`Div.php`)**: `Div.php` checked only whether the 7 characters before `[[div]]` were literally `[[/ul]]`/`[[/ol]]`, treating an unmatched literal `[[/ul]]` as a closed explicit list (`[[/ul]]<br />` instead of `<p>[[/ul]]</p>`). Counting preceding `[[ul`/`[[ol` openers vs closers ensures `$matches[5]` is set only when the closer actually closes an open explicit list.
5. **`refcorr343-11` (`Text_Wiki.php`)**: `recordEmptyRawPairParagraphs()` previously excluded empty angle-raw tokens (`@<>@`, `angle => true`), causing Stage-2 `libtidy` to drop `@<>@ @<>@` and `@@@@ @<>@` paragraphs. Removing `empty($tok[1]['angle'])` preserves `<p></p>` uniformly across all empty `Raw` token pairs (`@@@@` and `@<>@`).

## Live-Verified Controls Preserved

- `refcorr343-01`..`refcorr343-03`: Space-separated empty inline containers (`span`, `size`, `a` + `span`) inside `[[div]]` preserve `<div><p></p></div>` (PR `#1024`).
- `refcorr343-06`: `[[table]][[table_]]...[[/table]]` keeps `[[table]]` literal and parses the inner table.
- `refcorr343-08`: Heading trailing empty inline containers and comments (`+ Head [[span]][[a]][[/a]][[/span]]` / `+ Head [[span]][[/span]][!-- c --]`).
- `refcorr343-09`: Nested `[[math]]` with uppercase `[[/MATH]]` closer.
