# REFCORR98 — Remaining snapshot-120 live-parity fixes (W9 `[88]`, `[68]`) and audit of skipped candidates (`[36]`–`[37]`, `[55]`, `[13]`)

## Provenance

Zero live Wikidot network calls were made in this round (`live_access_in_this_round: false`). All fixes and audits rely solely on frozen saved-page captures already recorded on `sandbox-for-codex` and existing conformance records (`live-raw-angle-verify.json`, `conformance/contain/tabview/probe-captures.json`, `muse-mw03-t2-table-raw-comment-live.json`, `conformance/refcorr80/`, `conformance/refcorr90/`, `conformance/refcorr95/`).

## Corrections applied

1. **Discarded `@@foo @< >@ bar@@` before blank line / heading (`W9 [88]`, `live-raw-angle-verify::raw-basic`)** — `text-wiki/Text/Wiki/Parse/Default/Raw.php`:
   - Relaxed the REFCORR97 (`#2618`) empty-Raw-token condition from `$betweenLines` (requiring both a preceding non-empty line and a following non-empty line) to `$afterLine` (requiring a preceding non-empty line). When a discarded `@@... @<...>@ ...@@` line sits at the end of a paragraph before a blank line and heading (as in `ANGLE\n@@@<@@\n@@>@@@\n@@foo @< >@ bar@@\n\n++ Angle Brackets`), emitting the empty `Raw` token preserves the trailing `<br />\n</p>` matching live Wikidot while keeping standalone `@@foo @< >@ bar@@` at 0 `Raw` tokens (preserving `refcorr81`, `refcorr85`, and `refcorr90` pins) and keeping between-lines `@@>@@@\n@@foo @< >@ bar@@\n@@a >@ b@@` unchanged.
2. **Echoed `[[tabview class="x"]]` opener attribute spacing (`W9 [68]`, `tabview/probe-captures::p08-view-class`)** — `text-wiki/Text/Wiki/Parse/Default/Tabview.php`:
   - Appended a single ASCII space after the doubled opener attribute prefix (`$matches[1] . $matches[1]`) when non-empty, separating it from the `Tabview` start token so `libtidy` emits `class=&quot;x&quot; class=&quot;x&quot; \n<script...>` matching live Wikidot, while leaving attribute-free `[[tabview]]` byte-identical.

## Audited candidates skipped (no code change)

1. **`W9 [36]`–`[37]` `Url.php` (`refcorr80::t5-0699`, `t5-0702`: `[*http://ab|\c]` / `[*http://ab|\c<NBSP>label]` `target="_blank"`)**:
   - **Skipped**: `conformance/refcorr80/captures.json` explicitly flags `target_attribute_observed: false` (the frozen capture reconstructed fragment HTML from decoded `href` and link text without observing `target` attributes), so the apparent diff against `live` in W9 is an unobserved-attribute capture artifact rather than live evidence that `target="_blank"` is omitted. Moreover, `conformance/refcorr80/verify_refcorr80.py` explicitly pins `target == '_blank'` on `t5-0699` and `t5-0702`.
2. **`W9 [55]` `Raw.php` / `Comment.php` (`mw-03/muse-mw03-t2-table-raw-comment-live::repro`)**:
   - **Skipped**: False positive caused by batch-page cross-case bleed (`ARTIFACT_BATCH_BLEED`) on `ftml-batch-verify-20261208-183235-3200cdb3` (rev `1548884737`). In `repro` (`[!-- a@@ --]@@@@x`), live runs `Raw` before `Comment`, tokenizing `@@ --]@@` and leaving `[!--` unclosed; that unclosed comment swallowed the next two cases (`no-comment` and `comment-no-raw`, both `found: false` in the capture) up to `comment-no-raw`'s `--]`, stitching `repro`'s `[[table]]` with `comment-no-raw`'s `x[[/cell]]...`. The sibling case `comment-raw-plain` (`[!-- a@@ --]@@@@x`) in the same capture confirms live renders `<p>[!&#8212; a<span style="white-space: pre-wrap;">&#32;--]</span>@@x</p>`, matching `wikidot-php-reference` byte-for-byte.
3. **`W9 [13]` `Span.php` (`ftml-g8-div-span-table-20261208-051455-8a2cc95f::2299_nested_span_underscore`)**:
   - **Skipped**: Directly contradicts existing live-backed verifiers `conformance/refcorr90/verify_refcorr90.py` (which pins `[[span_]][[span_]]leaf[[/span]][[/span]]` -> `<span><span>leaf</span></span>`) and `conformance/refcorr95/verify_refcorr95.py` (which pins live `muse-probe-r2para-x-x2-03-scored-span-in-div`: `[[div]]\n[[span_]]100[[/span]]\n[[/div]]` -> `<p>[[div]]<span>100</span>[[/div]]</p>`). The batch page `ftml-g8-div-span-table-20261208-051455-8a2cc95f` also exhibits cross-case `[[div]]` corruption across the 7 `case-2299_*` cases (5 of 7 `case-2299_*` divs are missing from `amc_body`, and single `[[span_]]leaf[[/span]]` renders double `<span><span>leaf</span></span>`).

## Validation

- `php -l` passed on both modified PHP files (`Raw.php`, `Tabview.php`).
- `python3 conformance/refcorr98/verify_refcorr98.py`: PASS (2 live-backed corrections, 4 nonregression controls, 2/2 `snapshot-121` before-copies).
- Full tree-enumerated verifier sweep (all 73 `conformance/**/verify_*.py`): 73/73 PASS with 0 failures and zero older verifiers modified.
