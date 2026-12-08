# REFCORR94 — Live-parity corrections across N2/N3/N10 issues (#2448–#2462)

## Provenance

Zero live Wikidot network calls were made in this round (`live_access_in_this_round: false`). All 11 PHP reference bugs are grounded in frozen saved-page captures already recorded on `sandbox-for-codex` and cited in `Rokurolize/ftml` issues `#2448`, `#2449`, `#2450`, `#2451`, `#2452`, `#2454`, `#2456`, `#2457`, `#2458`, `#2461`, and `#2462`.

## Corrections applied

1. **`[[size ...]]` leading/trailing newlines in opener (`#2448`)** — `text-wiki/Text/Wiki/Parse/Default/Size.php`:
   - Removed the over-broad REFCORR93 `#2395` newline rejection so `[[size 2em\n]]`, `[[size 2em\n\n]]`, and `[[size \n2em\n]]` render `<span style="font-size:2em;">x</span>` as proven by isolated saved-page captures (`gate2258-sizeiso-20261208-043917-b7a48515`, `ftml-dom-a-size-two-20261208-021143-c6e9367a`), while mid-value newlines (`[[size 2\nem]]`) remain rejected.
2. **Inline horizontal-whitespace-only `[[size]]` and `[[span]]` between text (`#2457`)** — `text-wiki/Text/Wiki/Parse/Default/Size.php`, `text-wiki/Text/Wiki/Parse/Default/Span.php`:
   - Retained hoisted horizontal whitespace outside the `type => 'empty'` atom (`$empty . $leadSpace . $trailSpace`) so `a[[size 120%]]   [[/size]]b` and `a[[span ...]]   [[/span]]b` preserve a separating space (`<p>a b</p>`) while `Tighten` still trims standalone and paragraph-edge spaces.
3. **Freelink hash-router anchor text, multi-space href collapse, and 60-char trailing colon (`#2449`, `#2450`, `#2451`)** — `text-wiki/Text/Wiki/Parse/Default/Freelink.php`:
   - Preserved the trailing `/` before `/#/` in unlabeled hash-router URL anchor text (`https://music.163.com/`).
   - Collapsed consecutive spaces in external/absolute-path `href` values to a single `%20`.
   - Stripped trailing `:` as well as `-` at the 60-character `unixName` truncation boundary (`rtrim(substr($page, 0, 60), '-:')`).
4. **`[[user anonymous]]` / `[[*user Anonymous]]` plain rendering (`#2452`)** — `text-wiki/Text/Wiki/Render/Xhtml/User.php`:
   - Special-cased `$unixName === 'anonymous'` to return plain text `Anonymous` without `<span class="printuser">` or avatar wrappers.
5. **Underline (`__`) pairing across explicit `[[ul]][[li]]` inside blockquote (`#2454`)** — `text-wiki/Text/Wiki/Parse/Default/List.php`, `text-wiki/Text/Wiki/Parse/Default/Paragraph.php`:
   - Tagged synthetic `\n\n` lead separators injected by `List.php` before explicit `[[ul]]`/`[[ol]]` and collapsed them in `Paragraph::collapseInlineListLeadSeparators()` after `<p>` wrapping, allowing downstream inline rules (`Underline`, `Strikethrough`) to pair across the list and rely on `libtidy` to split the spans.
6. **Explicit `[[ul]][[li]]` block-child trailing `<br />` and inline prose-preceded `[[ul]]` (`#2456`)** — `text-wiki/Text/Wiki/Parse/Default/List.php`, `text-wiki/Text/Wiki/Parse/Default/Paragraph.php`:
   - Removed `'Note'`, `'Divalign'`, and `'Collapsible'` from `List::explicitBodyEndsWithBlock()` so final `[[note]]`/`[[=]]`/`[[collapsible]]` children inside `[[li]]` emit `<br />` before `</li>`.
   - Updated `Paragraph::runIsBlockLead()` and `List::parse()` EOF `<br />` insertion so `before [[ul]][[li]]a[[/li]][[/ul]]` renders `<p>before</p>\n<ul>\n<li>a</li>\n</ul>`.
7. **Nested `[[a href="..."]]` pairing and scored `[[a_]]` heading/block isolation (`#2458`, `#2461`)** — `text-wiki/Text/Wiki/Parse/Default/Anchor.php`:
   - Split nested `[[a...]]` openers into sibling `<a>` elements at paragraph/block start even with a single `[[/a]]` closer (`[[a href="/A"]]x[[a href="/B"]]y[[/a]]`), while keeping mid-line/mid-paragraph nested openers literal inside the outer `<a>` and consuming extra matching `[[/a]]` closers (`x [[a href="/1"]]a [[a href="/2"]]b [[a href="/3"]]c[[/a]] d[[/a]] e[[/a]]`).
   - Prevented scored `[[a_]]` from pulling onto a preceding heading line or pulling a following block directive (`[[div_]]`, etc.) onto the same line.
8. **Multiline attributes on `[[html ...]]` (`#2462`)** — `text-wiki/Text/Wiki/Parse/Default/Html.php`:
   - Allowed newlines inside `[[html ...]]` opener attributes (`[^\]]*`) and collapsed attribute whitespace (`\s+` -> `' '`).

## Reconciled older verifiers (non-destructive addenda)

- `conformance/refcorr85/verify_refcorr85.py`: superseded `1951-anchor-nested-unclosed-inner-opener` with isolated live proof (`ftml-batch-verify-20261207-094415-3d658a89::exact-plain-one-close`).
- `conformance/refcorr93/verify_refcorr93.py`: superseded `i2395-size-leading-nl` and `i2395-size-trailing-nl` with isolated live proof (`gate2258-sizeiso-20261208-043917-b7a48515`, `ftml-dom-a-size-two-20261208-021143-c6e9367a`) after confirming the refcorr93 batch page was shadowed by earlier unclosed `s5`.

## Validation

- `php -l` passed with zero syntax errors on all 8 modified PHP files.
- `python3 conformance/refcorr94/verify_refcorr94.py`: PASS (19 live-backed corrections, 3 nonregression controls, 8/8 `snapshot-116` before-copies).
- Full verifier sweep (`run_verifier_sweep.py`): 69/69 PASS.
