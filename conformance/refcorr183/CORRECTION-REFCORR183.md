# REFCORR183 — Form (Parse/Render) & Concatlines live-parity fixes (`#408`, `#409`, `#410`)

## Issues Fixed
- `Rokurolize/wikidot-php-reference#408`: `Text_Wiki_Parse_Form::$regex` lacked an end-of-line (`$`) anchor after `\[\[\/form\]\]`, matching `[[form]]` blocks even when the closing `[[/form]]` line had trailing text (`[[/form]] tail`) or trailing spaces before a newline (`[[/form]]  \n...`), whereas live Wikidot leaves such blocks as plain wikitext.
- `Rokurolize/wikidot-php-reference#409`: `Text_Wiki_Render_Xhtml_Form::token()` converted `&#32;&#32;` pairs to `&nbsp;&#32;` only at line start, whereas live Wikidot applies left-to-right `&nbsp;&#32;` pair conversion to consecutive spaces anywhere on a rendered `[[form]]` line (mid-line and trailing, including trailing spaces on the `[[form]]` opener line).
- `Rokurolize/wikidot-php-reference#410`: `Text_Wiki_Parse_Concatlines::parse()` used a greedy `.*` in `/^\[\[div_?(?:[ \t].*)?\]\]$/i`, allowing the attribute tail to span across `]]` and misclassify single-line `[[div ...]]...[[/div]]` / `[[div_ ...]]...[[/div]]` as a standalone opener, inserting a spurious space after `\\\n`.

## Fix
- `text-wiki/Text/Wiki/Parse/Default/Form.php`: Anchor `\[\[\/form\]\]` to end-of-line/EOF with `$` under `/ims`.
- `text-wiki/Text/Wiki/Render/Xhtml/Form.php`: Replace the leading-only `while` loop with `str_replace('&#32;&#32;', '&nbsp;&#32;', $line)` across the entire escaped line.
- `text-wiki/Text/Wiki/Parse/Default/Concatlines.php`: Restrict the attribute tail to `(?:(?!\]\]).)*` so it cannot cross a closing `]]`.

## Verification
- 16 live-verified cases on `sandbox-for-codex.wikidot.com` (6 corrections + 5 variations + 5 controls across `#408`, `#409`, `#410`): 16/16 byte-exact match, before-render replay 100% matched.
