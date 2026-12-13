# REFCORR295 — Scored `[[div_]]` Inline on `:` Deflist Parity (#852)

## Issue Fixed

- **#852 (`Div.php`)**: When scored `[[div_]]` opened inline on a `:` definition-list line (`: t1 : [[div_]]\n...\n[[/div]]`), `Div.php` previously retained a trailing `\n` before `$end` and appended `$deflistInlineEndNl = "\n"` after `$end` (`REFCORR293` `#847`). Because of the `\n` before `$end`, `Deflist` closed `</dd></dl>` before `$end`, orphaning `</div>` outside `<dl>` — which split consecutive `: ` items into two `<dl>`s, prematurely closed an enclosing `[[collapsible]]` `<div class="collapsible-block-content">`, and turned multiline `line2<br />\nafter` into `line2\n<p>after</p>`.
- Fixed by dropping the trailing `\n` before `$end` when `$inlineDeflist` holds (matching `$inlineTableCell`) and removing `$deflistInlineEndNl`.

## Live Verification

- **Account**: Account B (`https://sandbox-for-codex.wikidot.com`)
- **Slugs**: `w168-rc295-01` .. `w168-rc295-10` (10 cases, `saved_source_matches=True`, authenticated AMC `list/ListPagesModule` `separate="yes"` `%%content%%`)
- **Result**: `10/10` live-verified cases match `captures.json` and `expected.json`; `conformance/refcorr293` (`#847`) remains `16/16 PASS`.
