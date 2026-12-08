# REFCORR93 — L2/L3 live-parity fixes (#2393–#2401)

## Provenance

Zero live Wikidot network calls were made in this round (`live_access_in_this_round: false`). All corrections are grounded in frozen saved-page captures already recorded in `Rokurolize/ftml` issues `#2393`–`#2401` and `/tmp/l-wave/l3/live-batch.json` (on `sandbox-for-codex`):

- `#2393`: `ftml-batch-verify-20261208-051619-1efaade5` (rev `1548874406`), `ftml-k3-ifexpr-edge-20261208-081641-09dea41c` (rev `1548875902`).
- `#2394`: `ftml-adopt-2235-20261208-033436-1043a042` (rev `1548872817`), `ftml-adopt-2247-20261208-033732-67344754` (rev `1548873061`).
- `#2395`: `ftml-gem-f5-center-size-20261208-041327-4242d728` (rev `1548873809`).
- `#2396`: `ftml-g10-foot-toc-mod-20261208-051430-b6a38796` (rev `1548874368`) and `conformance/refcorr85` `1900-empty-toc-headings`.
- `#2397`: `ftml-batch-verify-20261207-090141-afba8201` (rev `1548854790`).
- `#2398`: `ftml-batch-verify-20261208-013051-45b207c1` (rev `1548871416`).
- `#2399`: `ftml-batch-verify-20261207-141144-0b9626d4` (rev `1548860573`), `ftml-batch-verify-20261207-085209-9cffa812` (rev `1548854680`).
- `#2400`: `ftml-g8-div-span-table-20261208-051455-8a2cc95f` (rev `1548874380`).
- `#2401`: `ftml-l3-audit-20261208-101327-bd2b2ad2` (rev `1548876801`, `/tmp/l-wave/l3/live-batch.json`: `l3-19-embed-entity-on`).

## Corrections applied

1. **`[[#if]]` branch whitespace preservation (`#2393`)** — `text-wiki/Text/Wiki/Parse/Default/Iftags.php`:
   - Aligned `[[#if]]` with `Ifexpr::evalBody()`: trimmed only trailing horizontal whitespace (`rtrim($parts[$lastIdx], " \t")`) before `]]` and removed `trim(..., ' ')` on the selected branch so leading/trailing spaces on true branches and leading whitespace on false branches are preserved (fixing `X[[#if 1 |   a   | b]]Y`, `X[[#if 0 | a |   b   ]]Y`, `X[[#if 0 | a |\tb\t]]Y`, and `[[code[[#if 1 |  type="c" | ]]]]`).
2. **`[[form]]` start-of-line anchor (`#2394`)** — `text-wiki/Text/Wiki/Parse/Default/Form.php`:
   - Anchored `Text_Wiki_Parse_Form::$regex` to start-of-line (`^` with `/ims`) so indented, mid-line, colon-prefixed, and quote-prefixed `[[form]]...[[/form]]` blocks remain ordinary wikitext while root SOL `[[form]]` blocks still render as pre-wrap lines.
3. **`[[size ...]]` opener newline rejection (`#2395`)** — `text-wiki/Text/Wiki/Parse/Default/Size.php`:
   - Rejected matches whose opener head (`[[size...]]`) contains `\r` or `\n` (`preg_match('/\A\[\[size[^\]]*[\r\n]/i', $matches[0])`) before `trim($matches[1])`, returning `$matches[0]` literally while preserving nested-opener shadowing (`s5_malformed_nl_shadows_inner`).
4. **Whitespace-only heading omission (`#2396`)** — `text-wiki/Text/Wiki/Parse/Default/Heading.php`:
   - Returned `''` in `Text_Wiki_Parse_Heading::process()` when `$text` is empty after `rtrim($matches[3], " \t")` so `+ `, `++ `, and `++++++   ` emit nothing and do not consume a `tocN` ID.
5. **Invalid-name `[[# ...]]` on definition-list lines (`#2398`)** — `text-wiki/Text/Wiki/Parse/Default/Anchor.php`:
   - Left invalid-name `[[# ...]]` literal in `parseNamedAnchors()` when sitting on a `: ` definition-list line containing ` : `, allowing `Deflist` to split `: [[# a : b]]` into `<dl><dt>[[# a</dt><dd>b]]</dd></dl>`.
6. **Explicit `[[ul]]`/`[[ol]]`/`[[li]]` blank-line and boundary parity (`#2399`)** — `text-wiki/Text/Wiki/Parse/Default/List.php`:
   - Inside a `[[div]]` wrapper, split blank-line-separated runs of a no-`[[li]]` explicit list into `<p>...</p>` paragraphs while preserving the `REFCORR87` (`#2184`) bare final run at page root.
   - Stripped leading and trailing blank lines inside `[[li]]...[[/li]]` without emitting spurious `<br />` tags.
   - Emitted a `Newline` (`<br />`) separator between `[[/ul]]`/`[[/ol]]` and an immediately following `Heading` (`+ H`) or `Horiz` (`----`) token.
7. **Trailing space inside `[[a]]` before closing inline emphasis (`#2400`)** — `text-wiki/Text/Wiki/Parse/Default/Anchor.php`:
   - Suppressed hoisting `$suffix = ' '` outside `[[/a]]` when immediately followed by a closing inline delimiter (`**`, `//`, `__`, `--`) whose matching opener appears earlier on the same line, so `**[[a href="http://example.com/p"]]text [[/a]]**` renders `<p><strong><a href="http://example.com/p">text</a></strong></p>`.
8. **`[[embed]]` HTML entity decoding before scheme filtering (`#2401`)** — `text-wiki/Text/Wiki/Render/Xhtml/Embed.php`:
   - Decoded HTML character references (`html_entity_decode($sm[2], ENT_QUOTES | ENT_HTML5, 'UTF-8')`) on `iframe` `src` before checking `javascript:` / `vbscript:` prefixes, suppressing `<iframe src="&#106;avascript:alert(1)"></iframe>`.

## Audited issue requiring no code change

- **`#2397` (`Comment` vs `Concatlines` rule ordering)**: Not a PHP reference bug. On live batch page `ftml-batch-verify-20261207-090141-afba8201` (rev `1548854790`), `Comment` ran **before** `Concatlines`, so the unclosed `[!--` in `1998-comment-closer-continuation` (`a[!--x--\\\n]b`) did not close at `--\\\n]` and swallowed the two subsequent cases (`1998-comment-closer-continuation-tail` and `1998-comment-control`, both `found: false`) up to `--]` inside `1998-comment-control`, leaving `<p>ab</p>` inside the first case div. Furthermore, `2007-backslash-comment-tail` (`\\[!--x--]\nz` -> `<p>\z</p>`) on the very same saved page proves live Wikidot runs `Comment` before `Concatlines`. `snapshot-115` already reproduces both the multi-div batch page and `2007-backslash-comment-tail` byte-for-byte; `text-wiki/Text/Wiki.php` is deliberately left unchanged.

## Reconciled older verifiers

- `conformance/refcorr37/verify_refcorr37.py`: non-destructive `REFCORR93` addendum reconciling `PROBE-DEGENERATE` empty-heading lines (`+ `, `++ `) superseded by `#2396` without modifying `expected.json` or `captures.json`.
- `conformance/refcorr85/verify_refcorr85.py`: non-destructive `REFCORR93` addendum restoring `snapshot-107` `Heading.php` in `baseline_tree()` and reconciling `1900-empty-toc-headings` (now matching its own `captures.json` `live_html` of 4 `<h1>` elements) and `1900-list-heading-anchor-cross` without modifying `expected.json`, `before-render.jsonl`, or `after-render.jsonl`.

## Validation

- `php -l` passed with zero syntax errors on all 7 modified PHP files.
- `python3 conformance/refcorr93/verify_refcorr93.py`: PASS (23 live-backed corrections, 2 mechanism variations, 4 nonregression controls, 7/7 `snapshot-115` before-copies).
- Full verifier sweep across `conformance/**/verify_*.py`: 68/68 PASS.
