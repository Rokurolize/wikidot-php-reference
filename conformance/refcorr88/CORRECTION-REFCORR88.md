# REFCORR88 — Live-blindspot fixes (#2215, #2216, #2217, #2218, #2219, #2220, #2251)

## Provenance

Zero live Wikidot network calls were made in this round (`live_access_in_this_round: false`). All 7 corrections are grounded in frozen saved-page captures already recorded in `Rokurolize/ftml` issues `#2215`–`#2220` and `#2251` on `sandbox-for-codex`:

- `#2215`, `#2216`, `#2217`: `https://sandbox-for-codex.wikidot.com/ftml-batch-verify-20261207-232856-9c06b10c` (rev `1548870556`, sha256 `9c06b10c24bacbfc4f8ea8c018e4bff33d1a1be8dbdfcb6b4f9d8bd2acc5dfbf`).
- `#2218`, `#2219`, `#2220`: `https://sandbox-for-codex.wikidot.com/ftml-batch-verify-20261207-232727-7e2e0c18` (rev `1548870552`, sha256 `de47b13827735e76ee186ec158feee916dc4ac381abf430a9f0a6b25e7f659b0`).
- `#2251`: `http://sandbox-for-codex.wikidot.com/ftml-dom-a-2060-20261208-015923-440746b3` (rev `1548871710`), `ftml-dom-a-2060b-20261208-020629-376d1feb` (rev `1548871776`), `ftml-dom-a-2060-bare-20261208-020524` (rev `1548871760`), and `ftml-dom-a-2060-bare-raw-20261208-020721` (rev `1548871774`).

## Corrections applied

1. **Angle-raw HTML 4.01 named-entity table (`#2215`)** — `text-wiki/Text/Wiki/Parse/Default/Raw.php`:
   - Switched `wikidotDecodeRawEntityBody()` from `ENT_QUOTES | ENT_HTML5` to `ENT_QUOTES | ENT_HTML401`, so HTML 4.01 named entities (`&copy;`, `&nbsp;`, `&mdash;`, `&quot;`) still decode while HTML5/XML-only entities (`&apos;`, `&CounterClockwiseContourIntegral;`) stay literal and escape to `&amp;apos;`, `&amp;CounterClockwiseContourIntegral;`.

2. **Generic `[[embed]]` `<iframe>` libtidy normalization (`#2216`)** — `text-wiki/Text/Wiki/Render/Xhtml/Embed.php` and `text-wiki/Text/Wiki.php`:
   - Removed the REFCORR85 pre-Tidy `trim($m[3], " \t\r\n")` pass on generic `<iframe>` quoted attribute values.
   - Triggered `Wiki::purifyRecoveredHtml` when an `Embed` token renders an `<iframe...>` (`$sawEmbedIframe`), so live's libtidy pass collapses whitespace runs while preserving single edge spaces on text attributes (`title=" a b "`), expands boolean attributes (`allowfullscreen="allowfullscreen"`), trims `width=" x "` to `width="x"`, and serializes U+00A0 in attributes as `&nbsp;`.

3. **Date `format="0"` truthiness (`#2217`)** — `text-wiki/Text/Wiki/Render/Xhtml/Date.php`:
   - Changed `if ($format !== '')` to `if ($format)`, matching live's PHP truthy check so `[[date 0 format="0"]]` omits `format_0` and renders `<span class="odate time_0">01 Jan 1970 00:00</span>`.

4. **`[[#if ...]]` true-branch split at second separator (`#2218`)** — `text-wiki/Text/Wiki/Parse/Default/Iftags.php`:
   - Recorded `$secondSep` in `evalHashIf()` and sliced `$whenTrue` up to `$secondSep` rather than `$lastSep`, so `[[#if 1 | a | b | c]]` renders `<p>a</p>` instead of `<p>a | b</p>`.

5. **Module blank-line-only body closer preservation (`#2219`)** — `text-wiki/Text/Wiki/Parse/Default/Module.php`:
   - Extended the `process()` re-emit guard (`$rawBody !== '' && (trim($rawBody) === '' || $this->textHasTokenRule($rawBody, 'Html'))`) so a blank-line or whitespace-only body leaves `[[/module]]` as literal `<p>[[/module]]</p>`, matching zero-byte empty-body behavior.

6. **Tabview panel ID first index fixed at `0` (`#2220`)** — `text-wiki/Text/Wiki/Render/Xhtml/Tabview.php`:
   - Changed `tabStart` panel IDs from `wiki-tab-{tabviewId}-{tabId}` to `wiki-tab-0-{tabId}` while keeping distinct `wiki-tabview-{tabviewId}` container IDs and script bindings.

7. **Empty inline construct paragraph suppression (`#2251`)** — `text-wiki/Text/Wiki/Parse/Default/Tighten.php`:
   - Added `Tighten::suppressEmptyInlineParagraphs()` before empty-Raw stripping (when no literal U+FFFD is present), removing `Paragraph` start/end pairs whose entire body consists of empty inline tokens (`Size` `type='empty'`, `Span` `type='empty'`, or empty angle-raw `Raw` with `angle=true`, plus optional ASCII spaces/tabs). This eliminates `<p></p>` for standalone and container-wrapped `[[size ...]][[/size]]`, `[[span]][[/span]]`, and `@<>@` while preserving the live-proven REFCORR49 `<p></p>` for non-angle `@@@@ @@@@`.

## Reconciled older verifiers

All historical `expected.json`, `before-render.jsonl`, and `after-render.jsonl` files remain untouched as provenance:

- `conformance/formraw/verify_refcorr_next.py`: reconciled `a-real-5018-empty` and `a-syn-empty` (`@<>@` -> `""` per `#2251`).
- `conformance/refcorr37/verify_refcorr37.py`: reconciled `PROBE-LAYOUT` (`wiki-tab-0-<tabId>` per `#2220`).
- `conformance/refcorr57/verify_refcorr57.py`: reconciled `container-empty-framing-matrix` (`wiki-tab-0-<tabId>` per `#2220`).
- `conformance/refcorr59/verify_refcorr59.py`: reconciled `tab-empty-fragment-matrix` and `tab-empty-fragment-matrix-round2` (`wiki-tab-0-<tabId>` per `#2220`).
- `conformance/refcorr84/verify_refcorr84.py` (+ addendum in `CORRECTION-REFCORR84.md`): reconciled nonregression control `control-size-attributed-div` (`<div class="x"></div>` per `#2251`).
- `conformance/refcorr85/verify_refcorr85.py` (+ addendum in `CORRECTION-REFCORR85.md`): reconciled `2100-embed-iframe-quoted-edge-whitespace` and `control-embed-nbsp` (`height="&nbsp;"` under `purifyRecoveredHtml` per `#2216`) and restored `snapshot-107:text-wiki/Text/Wiki.php` in its baseline replay copy.

## Validation

- `php -l` passed with zero syntax errors on all 8 modified PHP files.
- `python3 conformance/refcorr88/verify_refcorr88.py`: PASS (13 live-backed corrections, 2 mechanism variations, 9 nonregression controls, 8/8 `snapshot-110` before-copies).
- Full verifier sweep (`python3 /home/roku/.local/state/wikijump/muse-bhl/php-refcorr85-prep/run_verifier_sweep.py /home/roku/src/Rokurolize/wikidot-php-reference /tmp/refcorr88-sweep 360`): 63/63 PASS (PHP 8.6.0, Python 3.15.2, libtidy 5.8.0).
