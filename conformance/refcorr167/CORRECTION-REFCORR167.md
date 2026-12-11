# REFCORR167 — Wave 56 Slot 2 (`Raw.php`, `Tableadv.php`, `TableadvHelper.php`)

Fixes three live-parity divergences against `sandbox-for-codex.wikidot.com`:

- `#347` (`text-wiki/Text/Wiki/Parse/Default/Raw.php`): In the cross-line `@@...\n@@` branch, restrict the pure empty-space fast path (`\xFE\xFE`) to `$run === 2` so a 3-`@` opener (`@@@\n@@`, such as the 3 trailing `@` bytes left after `@<c>@` in `@@@@<c>@@@@\n@@open x@@`) retains its extra `@` as a `<span style="white-space: pre-wrap;">@</span>` token before the cross-line space.
- `#350` (`text-wiki/Text/Wiki/Parse/Default/Tableadv.php`, `text-wiki/Text/Wiki/Internal/TableadvHelper.php`): When an inner `[[table]]...[[/table]]` inside a cell fails to parse and stays literal, allow the outer table to close at that inner `[[/table]]` when the trailing gap begins with `[[/table]]`, leaving the remaining suffix plus the outer `[[/table]]` literal after the table without injecting an extra paragraph break after the literal closer in `applyOuterBoundary()`.
- `#352` (`text-wiki/Text/Wiki/Parse/Default/Raw.php`): Emit an empty `Raw` token for a discarded `@@... @<...>@ ...@@` span when it is immediately followed by a non-empty line (`$beforeLine`) in addition to `$afterLine` and `$inPipeCell`, preserving the leading `<br />` inside `<p>` when the discarded span follows a blank line or starts a document while keeping standalone discarded spans token-free.

Live-verified saved pages: `w55-s3-min-05b`, `w55-s3-min-08`, `w55-s3-min-10` (reused witnesses) and `w56-s2-347-xline3`, `w56-s2-350-trail`, `w56-s2-352-start` (Account A, AMC `list/ListPagesModule` `%%content%%` double-fetch with `saved_source_matches=true`).
