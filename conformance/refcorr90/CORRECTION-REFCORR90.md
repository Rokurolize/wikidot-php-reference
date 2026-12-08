# REFCORR90 — Live-Wikidot parity across 10 G5/G6/G8/G9 issues (#2269, #2272, #2274, #2282, #2294, #2296, #2298, #2299, #2300, #2301)

## Provenance

Zero live Wikidot network calls were made in this round (`live_access_in_this_round: false`). All 10 corrections are grounded in 4 frozen saved-page captures on `sandbox-for-codex.wikidot.com` (left in place):

- **G5 (`#2269`):** `https://sandbox-for-codex.wikidot.com/ftml-g5-links-email-20261208-051440-c3d5e589` (rev `0` / `1548874377`).
- **G6 (`#2272`, `#2274`):** `https://sandbox-for-codex.wikidot.com/gem-g6-typo-raw-inline-20261208-051439-e3b45733` (rev `0` / `1548874378`).
- **G8 (`#2294`, `#2296`, `#2299`, `#2300`, `#2301`):** `https://sandbox-for-codex.wikidot.com/ftml-g8-div-span-table-20261208-051455-8a2cc95f` (rev `0` / `1548874380`).
- **G9 (`#2282`, `#2298`):** `https://sandbox-for-codex.wikidot.com/ftml-gem-g9-media-special-20261208-051430-8e3f2afa` (rev `1` / `1548874391`).

## Corrections applied

1. **`#2269` (`text-wiki/Text/Wiki/Parse/Default/Freelink.php`)**: Made non-`://` opaque URL schemes (`mailto:`, `tel:`, `news:`, `sms:`, etc.) case-sensitive (lowercase only) in `freelink_is_url()`, so uppercase/mixed-case spellings (`MAILTO:`, `Tel:`, `NEWS:`, `SMS:`) slugify as local pages while `://` schemes remain case-insensitive and lowercase `mailto:` still links externally.
2. **`#2272` (`text-wiki/Text/Wiki/Parse/Default/Tt.php`)**: Restricted zero suppression to bare `{{0}}` (`$body === '0' && $leading === '' && $trailing === ''`), so space/tab-padded zero (`{{ 0 }}`, `{{ 0}}`, `{{0 }}`, `{{\t0\t}}`) renders `<tt>0</tt>` with hoisted edge spaces while bare `{{0}}` continues to suppress.
3. **`#2274` sub-case 3 (`text-wiki/Text/Wiki/Parse/Default/Raw.php`)**: Extended the REFCORR85 nested `@<...>@` discard check from `$run === 2` to `($run === 2 || $run === 3)`, so `@@@a @<x>@ b@@` renders empty on live.
4. **`#2282` (`text-wiki/Text/Wiki/Render/Xhtml/Code.php`)**: Stripped the empty `<pre></pre>` inside `<div class="hl-main">` when highlighted `[[code type="..."]]` has an empty or whitespace-only body, matching live post-Tidy `<div class="code">\n<div class="hl-main"></div>\n</div>`.
5. **`#2294` (`text-wiki/Text/Wiki/Parse/Default/Anchor.php`, `Colortext.php`, `Tighten.php`)**: Recorded `edge_lead` on `Anchor` start tokens when leading space is hoisted, extended `Colortext`'s REFCORR34 pre-inline edge restoration to `Anchor`, and added `Anchor` start-edge hoisting (only when `edge_lead` is set, leaving `Anchor` end edges untouched for REFCORR-next/REFCORR79) to `Tighten`, so `**[[a href="..."]] text[[/a]]**` (and `//`, `__`, `--`) parses as `<strong><a ...>text</a></strong>`.
6. **`#2296` (`text-wiki/Text/Wiki/Parse/Default/Tableadv.php`)**: Required empty head or leading ASCII whitespace after `[[table` (validated in `process()` to preserve REFCORR24 nested quoted-head backtracking) and after `[[row`, `[[cell`, `[[hcell`, rejecting non-space and Unicode suffixes (`\u200b`, `\u3000`, `\ufeff`, `\u200e`, `\u00a0`, `tablefoo`).
7. **`#2298` (`text-wiki/Text/Wiki/Parse/Default/Image.php`)**: Collapsed interior `[ \t\r\n]+` whitespace runs to a single space in quoted `[[image]]` attributes (`class`, `style`, `width`, `height`, `title`, `alt`), matching live post-Tidy attribute normalization.
8. **`#2299` & `#2300` (`text-wiki/Text/Wiki/Parse/Default/Paragraph.php`)**: Restricted `[[span_` openers in `tokenizeScoredSpans()` to require `]]` or leading ASCII whitespace (rejecting non-space/Unicode suffixes) and switched to innermost-first iterative matching so nested `[[span_]][[span_]]leaf[[/span]][[/span]]` renders `<span><span>leaf</span></span>`.
9. **`#2301` (`text-wiki/Text/Wiki/Parse/Default/List.php`)**: Scoped REFCORR10 empty-item sibling hoisting strictly to `attached_nested` lists outside an empty `[[li]][[/li]]`, and added nested `EXPLIST` body handling in `formatExplicitLiItem()` so `[[ul]]`/`[[ol]]` inside `[[li]]...[[/li]]` nests inside the outer `<li>`.

## Reconciled older verifiers

Zero older verifiers required reconciliation; all 64 pre-existing verifiers continue to pass unmodified.

## Validation

- `php -l` passed with zero syntax errors on all 11 modified PHP files.
- `python3 conformance/refcorr90/verify_refcorr90.py`: PASS (37 live-backed corrections, 0 variations, 11 nonregression controls, 11/11 `snapshot-112` before-copies).
- Full verifier sweep (`python3 /home/roku/.local/state/wikijump/muse-bhl/php-refcorr85-prep/run_verifier_sweep.py /home/roku/src/Rokurolize/wikidot-php-reference /tmp/refcorr90-sweep-final 360`): 65/65 PASS (PHP 8.6.0, Python 3.15.2, libtidy 5.8.0).
