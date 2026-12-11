# CORRECTION-REFCORR145: Wave 45 Slot 2 live-parity fix (#267)

REFCORR145 resolves the live-verified `Raw` `@<...>@` vs earlier `@@` precedence divergence filed from Wave 44 Slot 7 differential fuzzing against `sandbox-for-codex.wikidot.com` (`Rokurolize/wikidot-php-reference#267`, witness `w44-s7-min-raw`) and pins offline regression coverage across the full boundary matrix, scope variations, and non-regression controls. All verification ran 100% offline (`OFFLINE_LOCK=1 WIKIDOT_LIVE_DISABLED=1`) using the saved-page live HTML recorded in issue `#267`.

## Summary of fix

- `#267` (`text-wiki/Text/Wiki/Parse/Default/Raw.php`): Add `findDoubleAtClose($src, $n, $from)` and use it for `@@` closer lookups in `Text_Wiki_Parse_Raw::parse()`.
  - When a candidate closer run has length 2 (`@@`) and its second `@` opens a complete same-line `@<...>@` (`completeAngleRawAt($src, $n, $k - 1)`), skip past the angle raw (`$angleClose + 2`) and continue searching for a real `@@` closer, mirroring live Wikidot resolving `@<...>@` before `@@...@@`.
  - When no later `@@` remains on the line (`a@@ @@<span>x</span>@@`, `a@@ b @@<span>x</span>@@`, `@@line1\nline2@@ @@<span>x</span>@@`, `a@@ @@<a>@@`), the earlier `@@` stays literal text and the glued `@@<...>@` resolves via REFCORR140 (`#250`) as literal `@` + angle Raw token + trailing `@`.
  - Incomplete angle tags without a closing `>@` (`a@@ @@<a>b@@`), 3-`@` closer runs (`@@x@@@<a>@`, REFCORR37), and enclosed angle raws followed by a real `@@` closer (`a@@ @<a>@ @@`, REFCORR85/90) keep their exact existing behavior.
