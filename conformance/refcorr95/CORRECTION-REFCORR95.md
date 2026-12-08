# REFCORR95 — Live-parity corrections across P1–P5 issues (#2493–#2528)

## Provenance

Zero live Wikidot network calls were made in this round (`live_access_in_this_round: false`). All 21 PHP-side issues (14 pure PHP reference bugs + 7 shared blindspots) are grounded in frozen saved-page captures already recorded on `sandbox-for-codex` and cited in `Rokurolize/ftml` issues `#2493`, `#2495`, `#2497`, `#2498`, `#2499`, `#2500`, `#2501`, `#2502`, `#2503`, `#2504`, `#2505`, `#2512`, `#2516`, `#2518`, `#2519`, `#2520`, `#2521`, `#2525`, `#2526`, `#2527`, and `#2528`.

## Corrections applied

1. **Consecutive explicit `[[ul]]`+`[[ol]]` trailing `<br />` regression (`#2495`)** — `text-wiki/Text/Wiki/Parse/Default/List.php`:
   - Fixed `$inlinePreceded` at EOF to exclude token delimiters (`$source[$sPos - 1] !== $delim`) so `[[/ul]]` immediately preceding `[[ol]]` retains the trailing `<br />` after `</ol>`.
2. **`[[html]]` iframe attribute order (`#2497`, `#2518`) & raw body hashing (`#2518`)** — `text-wiki/Text/Wiki/Render/Xhtml/Html.php`, `text-wiki/Text/Wiki/Parse/Default/Html.php`, `text-wiki/Text/Wiki/Parse/Default/Rawold.php`:
   - Emitted `class="... html-block-iframe"` before `style="..."` when `class` is explicitly authored while preserving `style="..." class="html-block-iframe"` when only `style` is authored (`#2462`).
   - Recorded `tokenSource` on `Rawold` and restored `Raw`/`Rawold` placeholders back to original authored source in `Html::process()` before SHA1 hashing.
3. **U+FFFD delimiter collision & `@<...>@` vs `@@...@@` token ordering (`#2499`)** — `text-wiki/Text/Wiki.php`, `text-wiki/Text/Wiki/Parse/Default/Raw.php`:
   - Cancelled an immediately following literal `\xFF` against the closing delimiter of the last consumed original token in `renderLiteralUfffdRecovery()`.
   - Renumbered `Raw` tokens when both `@<...>@` and `@@...@@` occur in a document so angle-raw tokens precede double-at tokens while preserving single-pass left-to-right precedence.
4. **Scored `[[span_]]` newline consumption before `[[div]]` and `= H =` (`#2501`)** — `text-wiki/Text/Wiki/Parse/Default/Span.php`:
   - Tokenized `[[span_...]]...[[/span]]` early inside `Span::parse()` (before `Div` and `Center`), consuming surrounding line breaks so `[[div]]\n[[span_]]100[[/span]]\n[[/div]]` and `[[span_]]100[[/span]]\n= H =` stay inline.
5. **Bare URL autolink boundary & described URL label whitespace (`#2502`, `#2512`)** — `text-wiki/Text/Wiki/Parse/Default/Url.php`:
   - Narrowed the C4 bare-URL inline-math stop from `[[` to `[[$` so `[[http://example.com|here]][[/image]]` consumes through `]][[/image`.
   - Stripped leading spaces/tabs from described URL labels (`[https://example.com/a  two-spaces]`, `[https://example.com/a\ttab]`).
6. **Explicit list + table / blockquote / inline lead framing (`#2500`, `#2503`, `#2504`, `#2505`)** — `text-wiki/Text/Wiki/Parse/Default/List.php`, `text-wiki/Text/Wiki/Parse/Default/Paragraph.php`, `text-wiki/Text/Wiki/Parse/Default/Table.php`, `text-wiki/Text/Wiki/Parse/Default/Tableadv.php`:
   - Recognized literal `[[/table]]` at the end of `[[li]]` in `List::explicitBodyEndsWithBlock()` (`#2503`, `#2500 p03`).
   - Preserved trailing `List` `explicit_item_end`/`explicit_list_end` tokens after the final `||` of a simple table (`#2500 p13`).
   - Kept preceding lead lines bare before `[[ul]]` inside `[[cell]]` (`#2500 p02`), after bare `--` (`#2505`), and inside blockquotes closing immediately after `[[/ul]]` (`#2504`), while allowing multiple `Blockquote` end tokens before EOF for `>> [[ul]]` (`#2504`) and keeping `before [[ul]]...[[code]]...[[/ul]] after` bare (`#2505`).
   - Balanced crossed `[[div]]` tokens across `[[cell]]` boundaries (`#2500 p26`).
7. **Blockquote/explicit table unprefixed close & nested table after blockquote (`#2493`, `#2498`)** — `text-wiki/Text/Wiki/Parse/Default/Tableadv.php`:
   - Parsed `> [[table]] / > [[row]] / > [[cell]]A[[/cell]]` inside `<blockquote>` while leaving unprefixed `[[/row]]` and `[[/table]]` literal (`#2493`).
   - Kept inner `[[table]]`/`[[row]]` literal after `>` blockquote inside `[[cell]]`, promoted inner `[[cell]]` to a sibling `<td>`, and ejected trailing `*` list outside `</table>` (`#2498`).
8. **Math, inline math, highlighted code, and named anchors (`#2516`, `#2519`, `#2520`, `#2521`)** — `text-wiki/Text/Wiki/Parse/Default/Math.php`, `text-wiki/Text/Wiki/Render/Xhtml/Math.php`, `text-wiki/Text/Wiki/Parse/Default/Mathinline.php`, `wikidot-root/lib/Text_Highlighter/Text/Highlighter/Renderer/Html.php`, `text-wiki/Text/Wiki/Parse/Default/Anchor.php`:
   - Emptied `<div class="math-equation"></div>` while still advancing the equation counter when `[[math]]` contains `Raw`/`Rawold` (`#2516`).
   - Added `Rawold` to `Mathinline::$suppressRules` (`#2520`).
   - Used `ENT_COMPAT` in `Text_Highlighter_Renderer_Html::acceptToken()` so single quotes stay literal (`#2521`).
   - Collapsed hoisted trailing space runs on invalid named anchors (`[[#  spaced  ]]`) to a single space (`#2519`).
9. **Parser functions `#if` & `#expr` (`#2525`, `#2526`, `#2527`, `#2528`)** — `text-wiki/Text/Wiki/Parse/Default/Iftags.php`, `text-wiki/Text/Wiki/Parse/Default/Prefilter.php`, `text-wiki/Text/Wiki/Parse/Default/Expr.php`:
   - Evaluated wrong-case `[[#IF ...]]` / `[[#If ...]]` to `""` (`#2525`).
   - Preserved literal tabs in `[[#if]]` conditions across `Prefilter` tab expansion and trimmed only ASCII spaces in `Iftags` (`#2528`).
   - Checked `(float)$b == 0.0` before integer coercion for `%`, returning `false` on sub-1 floats like `5 % 0.5` (`#2526`).
   - Updated misplaced-comma diagnostic in `Expr.php` to ``parser error: missing token `(` or misplaced token `,` `` (`#2527`).

## Reconciled older verifiers (non-destructive addenda)

- `conformance/refcorr46/verify_refcorr46.py`: reconciled `line-positions` cell 10 `class`/`style` order (`#2497`/`#2518`); `expected.json` untouched.
- `conformance/refcorr51/verify_refcorr51.py`: reconciled `d04-html-dup-separated` `class`/`style` order (`#2497`/`#2518`); `expected.json` untouched.
- `conformance/refcorr90/verify_refcorr90.py`: reconciled `2299-span-scored-nested` baseline replay after moving scored `[[span_]]` tokenization into `Span.php` (`#2501`); all expected/after/token pins intact.

## Validation

- `php -l` passed with zero syntax errors on all 19 modified PHP files.
- `python3 conformance/refcorr95/verify_refcorr95.py`: PASS (32 live-backed corrections, 3 nonregression controls, 19/19 `snapshot-117` before-copies).
- Full verifier sweep (`run_verifier_sweep.py`): 70/70 PASS.
