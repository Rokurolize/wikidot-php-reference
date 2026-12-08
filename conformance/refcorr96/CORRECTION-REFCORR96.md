# REFCORR96 — Live-parity corrections across snapshot-118 issues (#2554–#2595)

## Provenance

Zero live Wikidot network calls were made in this round (`live_access_in_this_round: false`). All 6 confirmed PHP reference bugs (`#2554`, `#2566`, `#2567`, `#2568`, `#2569`, `#2595`) are grounded in frozen saved-page captures already recorded on `sandbox-for-codex` and cited in `Rokurolize/ftml`.

## Corrections applied

1. **`[[html]]` iframe SHA-1 hash regression with `[[code]]` (`#2567`)** — `text-wiki/Text/Wiki/Parse/Default/Html.php`:
   - Restricted `restoreRawSources()` to only restore `Raw` and `Rawold` tokens (`$this->wiki->tokens[$tid][0] === 'Raw' || 'Rawold'`) so earlier `Code` token delimiters remain intact in the hashed `[[html]]` payload (restoring `snapshot-117` and live SHA-1 `c063dd72cfd58a73072615a6fed2311e319e9da2`).
2. **Described URL leading-space hoisting regression (`#2566`)** — `text-wiki/Text/Wiki/Parse/Default/Url.php`:
   - Hoisted a single space outside the `Url` token in `processDescr()` when leading spaces/tabs are stripped from a non-empty label, allowing `Tighten` to fold/trim at whitespace and paragraph boundaries (`#2512`) while preserving ` <a ...>` when immediately preceded by non-whitespace (`BEGIN|[http://example.com/path\tEND]`, `EW [[/abc  def]`).
3. **Angle-raw (`@<...>@`) numeric entity decoding (`#2595`)** — `text-wiki/Text/Wiki/Parse/Default/Raw.php`, `text-wiki/Text/Wiki/Render/Xhtml/Raw.php`:
   - Rejected zero (`&#0;`), C0 controls other than HT/LF/CR (`9`/`10`/`13`), DEL (`0x7F`), C1 controls (`0x80`–`0x9F`), surrogates (`0xD800`–`0xDFFF`), out-of-range values (`>0x10FFFF`), and overflowing digit strings in `wikidotDecodeRawEntityBody()`, leaving them literal while keeping `0xFFFE`/`0xFFFF` -> U+FFFD.
   - Emitted `<span style="white-space: pre-wrap;"></span>` in `Text_Wiki_Render_Xhtml_Raw::token()` for HT/LF/CR-only angle-raw bodies (`@<&#9;>@`, `@<&#10;>@`, `@<&#13;>@`).
4. **Nested `[[a]]` single-closer literal preservation (`#2568`)** — `text-wiki/Text/Wiki/Parse/Default/Anchor.php`:
   - Changed `$splitCount` from `$atBlockStart ? $numInner : ...` to `($atBlockStart || strpos($body, "\n\n") !== false) ? $closeCount : 0` so unclosed inner `[[a...]]` openers stay literal inside the outer `<a>` as proven by standalone single-case saved live pages.
5. **Scored `[[a_]]` with nested `[[a]]` and two closers `<p>` wrapper (`#2569`)** — `text-wiki/Text/Wiki/Parse/Default/Anchor.php`, `text-wiki/Text/Wiki/Parse/Default/Paragraph.php`:
   - Removed `scored_nested_anchors` paragraph suppression so `[[a_ href="/1"]]a [[a href="/2"]]b[[/a]] c[[/a]]` wraps in `<p><a href="/1">a</a> <a href="/2">b</a> c</p>` matching its standalone single-case saved live page.
6. **`[[span]]` canonical attribute order (`#2554`)** — `text-wiki/Text/Wiki/Parse/Default/Span.php`:
   - Emitted standard `[[span]]` attributes in live Wikidot canonical order (`id`, `class`, `style`, `role`, `type`) followed by `data-*`.

## Audited issues requiring no code change

- **`#2570` (`[[size]]` opener leading/trailing newlines)**: False positive caused by batch-page cross-case contamination in `ftml-gem-f5-center-size-20261208-041327-4242d728`. Isolated single-case saved live pages pinned in `REFCORR94 (#2448)` (`gate2258-sizeiso-20261208-043917-b7a48515`, `ftml-dom-a-size-one`, `ftml-dom-a-size-two`) prove live Wikidot accepts `[[size 2em\n]]x[[/size]]` and `[[size \n2em\n]]x[[/size]]`.
- **`#2571` (`[!--...--]` across `--\\\n]`)**: Already adjudicated in `REFCORR93 (#2397)` on the same batch page (`ftml-batch-verify-20261207-090141-afba8201`), where `Comment` ran before `Concatlines` and swallowed subsequent cases; `2007-backslash-comment-tail` on the same page proves `Comment` precedes `Concatlines` on live Wikidot.
- **`#2572` (empty TOC headings `+ ` / `++ `)**: Already superseded in `REFCORR93 (#2396)` based on newer saved live captures (`ftml-g10-foot-toc-mod-20261208-051430-b6a38796` and `refcorr85` `1900-empty-toc-headings`) showing live omits whitespace-only heading lines.
- **`#2562` (`[[gallery]]` standalone error & serving-layer lightbox markup)**: Documented environment/serving boundary in `conformance/refval/gallery/SECTION.md` (`DB_PagePeer` offline harness stub and dynamic `gallery-box-<rand>` / CDN lightbox scripts). Deliberately left unchanged in the offline reference harness.

## Reconciled older verifiers (non-destructive addenda)

- `conformance/refcorr85/verify_refcorr85.py`: reconciled `1951-anchor-nested-unclosed-inner-opener` (restored to original `expected.json` per `#2568`) and `1951-anchor-scored-two-openers-two-closers` (`#2569`); `expected.json` and `after-render.jsonl` untouched.
- `conformance/refcorr94/verify_refcorr94.py`: reconciled `i2458-anchor-one-close` and `i2458-anchor-space-one-close` (`#2568`); `expected.json`, `captures.json`, and `after-render.jsonl` untouched.

## Validation

- `php -l` passed with zero syntax errors on all 7 modified PHP files.
- `python3 conformance/refcorr96/verify_refcorr96.py`: PASS (15 live-backed corrections, 3 nonregression controls, 7/7 `snapshot-118` before-copies).
- Full verifier sweep (`run_verifier_sweep.py`, 8 workers): 71/71 PASS.
