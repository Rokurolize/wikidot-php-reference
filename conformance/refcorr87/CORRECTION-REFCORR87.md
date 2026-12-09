# REFCORR87 — Live-audit fixes (#2162, #2184, #2190, #2195) and disposition of #2180 / #2182

## Provenance

Zero live Wikidot network calls were made in this round (`live_access_in_this_round: false`). All corrections are grounded in frozen saved-page captures already recorded in `Rokurolize/ftml` issues `#2162`, `#2184`, `#2190`, and `#2195` (double-fetch stable, saved-source verified on `sandbox-for-codex`):

- `#2162`: `https://sandbox-for-codex.wikidot.com/dom-e-math-20261207-113848-6ab9c6bd` (rev `1548857423`, sha256 `6ab9c6bd3a67de1dae20c09743e68af1ec95d8c4c82b4d8ed96e6ec669d5d25c`) and plain confirmation page `dom-e-plain-20261207-114016-4d71bf81`.
- `#2190`: `https://sandbox-for-codex.wikidot.com/ftml-batch-verify-20261207-195012-0907a430` (rev `1548868923`, sha256 `0907a4303cb5b8ca86a476cbabc4a219bf72346bf492f40f37f3d6d5c18845cd`).
- `#2195`: `https://sandbox-for-codex.wikidot.com/ftml-batch-verify-20261207-201523-98df5cf8` (rev `1548869125`, sha256 `98df5cf80dc88844f324b8cabbfe5490bdcf6535bdffec0b16463c912804b41c`).
- `#2184`: `https://sandbox-for-codex.wikidot.com/ftml-c-root-explicit-20261208a-plainul-two-paragraph-root` (rev `1548868322`, sha256 `a873d980bbd47e338fb1f58c8086655e1d4a5c841c74188b9772bc1ef7846cb1`) and `ftml-c-root-explicit-20261208a-plainul-textonly-root` (rev `1548868301`, sha256 `3b1455131c63cf9959a292c2b381fefffc03cf52bda06e10efb2dbc5f444fa0a`).

## Corrections applied

1. **Mathinline placeholder suppression and swallowed-footnote pruning (`#2162`)** — `text-wiki/Text/Wiki/Parse/Default/Mathinline.php`:
   - Added `'Span'`, `'Size'`, `'Iframe'`, `'File'`, `'Embed'`, and `'Table'` to `Text_Wiki_Parse_Mathinline::$suppressRules` so tokenized constructs from those rules inside `[[$ ... $]]` suppress the whole formula to `<span class="math-inline">$$</span>`.
   - Overrode `Mathinline::parse()` to prune any `Footnoteitem` span (and any emptied `Footnoteblock`) whose `Footnote` token was swallowed inside a suppressed inline math formula, so `[[$ x [[footnote]]f[[/footnote]] y $]]` emits `<p><span class="math-inline">$$</span></p>` with no orphaned footnotes footer.

2. **Span + Strikethrough crossing empty span (`#2162` / `#2143` item 4)** — `text-wiki/Text/Wiki.php`:
   - Triggered `purifyRecoveredHtml` when `<span style="text-decoration: line-through;"></span>` is present in rendered output; live's `purifyHtml` (libtidy 5.8.0) trims the empty strikethrough span, turning `[[span]]a --[[/span]]b--` into `<p><span>a b</span></p>`.

3. **Image link leading ASCII-whitespace acceptance for internal/wikilink targets (`#2190`)** — `text-wiki/Text/Wiki/Parse/Default/Image.php`:
   - Removed the blanket `ctype_space($options['attr']['link'][0])` guard. External URLs containing `://` with leading space/tab/CR/LF are still rejected by the anchored `$this->url` check immediately below, while non-external targets like `[[image a.jpg link=" x"]]` are accepted and percent-encoded to `href="/%20x"`.

4. **Iframe attribute NBSP entity spelling (`#2195`)** — `text-wiki/Text/Wiki/Render/Xhtml/Iframe.php`:
   - Serialized U+00A0 (`\xC2\xA0`) as `&nbsp;` in whitelisted non-`src` iframe attributes, matching live's `purifyHtml`/libtidy XHTML serialization.

5. **Explicit list no-`[[li]]` blank-line runs (`#2184`)** — `text-wiki/Text/Wiki/Parse/Default/Paragraph.php` and `text-wiki/Text/Wiki.php`:
   - Added `Paragraph::runHasExplicitNoneItemEnd()` so the final blank-line-separated run ending at `explicit_none_item_end` stays bare at page root rather than wrapping in `<p>`.
   - Triggered `purifyRecoveredHtml` when `<li style="list-style: none">` contains an interior `<p>` (three-run shape `t1\n\nt2\n\nt3`), matching live's `<ul>\n<li style="list-style: none">t1\n<p>t2</p>\nt3</li>\n</ul>\n<br />`.

## Audited issues requiring no code change

- **`#2182` (explicit list loose text before/between `[[li]]`)**: Already fixed in `snapshot-109` (`conformance/refcorr86/`). Verified directly on `snapshot-109`.
- **`#2180` (size nesting)**: Not a `snapshot-109` reference bug. On live Wikidot (and in `Text_Wiki`), `Size` runs before `Div`. Placing multiple cases with unclosed `[[size ...]]` openers inside `[[div class="case-..."]]` wrappers on the same batch page (`ftml-batch-verify-20261207-175002-fef01a84`) causes earlier unclosed `[[size ...]]` openers to consume `[[/size]]` closers in subsequent cases, producing empty `<div class="case-1"></div>`/`<div class="case-2"></div>` and stripping `[[/size]]` from `[[size 120%]][[size whatever]]x[[/size]]` and `[[size 120%]][[size 120%]][[size 120%]][[/size]]`. `snapshot-109` reproduces that exact batched `[[div]]` output; `Size.php` is deliberately left unchanged.

## Reconciled older verifiers

- `conformance/refcorr85/verify_refcorr85.py` (+ addendum in `CORRECTION-REFCORR85.md`): reconciled `1966-fn-01-footnote-in-math` and `1897-strikethrough-span-end-after-opener` without altering historical `expected.json` or `after-render.jsonl`.
- `conformance/refcorr86/verify_refcorr86.py` (+ addendum in `CORRECTION-REFCORR86.md`): reconciled nonregression control `control-text-only-no-li` without altering historical `expected.json`, `before-render.jsonl`, or `after-render.jsonl`.

## Validation

- `php -l` passed with zero syntax errors on all 5 modified PHP files.
- `python3 conformance/refcorr87/verify_refcorr87.py`: PASS (16 live-backed corrections, 2 mechanism variations, 8 nonregression controls, 5/5 `snapshot-109` before-copies).
- Full verifier sweep (`python3 /home/roku/.local/state/wikijump/muse-bhl/php-refcorr85-prep/run_verifier_sweep.py /home/roku/src/Rokurolize/wikidot-php-reference /tmp/refcorr87-sweep 360`): 62/62 PASS (PHP 8.6.0, Python 3.15.2, libtidy 5.8.0).

## Addendum (port of `54fa9c031c94`)

Two refinements from unmerged commit `54fa9c031c94` (`origin/fix/refcorr87-live-audit`) were ported onto `snapshot-125` and pinned in `conformance/refcorr102/verify_refcorr102_port_refcorr87_54fa9c03.py`:

1. **`#2184` two-run terminator.** The `2184-ul-noli-two-runs` snapshot-110 record pinned `<ul>\n<li style="list-style: none">firstsecond</li>\n</ul><br />`, one byte short of the frozen root capture `ftml-c-root-two-captures.json` (`<ul>\n<li style="list-style: none">firstsecond</li>\n</ul>\n<br />`, HTML SHA-256 `1b2fc2d3492bc8752ea65fe53dfb5c06e928b6d684d18a0e5a662fdc21daa0b8`). `text-wiki/Text/Wiki/Internal/ExplicitListParser.php` now sets `'trail' => $noLiMultiRun ? "\n" : ''` on `explicit_list_end`. Historical `captures.json`, `expected.json`, and `after-render.jsonl` remain untouched as snapshot-110 provenance; `verify_refcorr87.py` verifies the two superseded rows against the frozen root capture bytes.
2. **`#2190` Image leading-whitespace boundary.** `text-wiki/Text/Wiki/Parse/Default/Image.php` restores the snapshot-109 rejection of `\t\v\f\r\n` at index 0 of non-external `link=` values while preserving the live-measured U+0020 (`link=" x"` -> `href="/%20x"`) and NBSP acceptance.
