# REFCORR97 — Live-parity corrections across snapshot-119 U2 (#2616–#2619) and U1 live-batch issues

## Provenance

Zero live Wikidot network calls were made in this round (`live_access_in_this_round: false`). All 10 confirmed PHP reference bugs (U2 `#2616`, `#2617`, `#2618` and U1's 7 live-pinned bugs from `https://sandbox-for-codex.wikidot.com/u1-t4-batch-20261208-194017-5a3226ab`, revision `0` / `1548885398`) are grounded in frozen saved-page captures already recorded on `sandbox-for-codex`.

## Corrections applied

1. **Nested `[[ul]][[li]][[ul]]...[[/ul]][[/li]][[/ul]]` balancing (`#2616`)** — `text-wiki/Text/Wiki/Parse/Default/List.php`:
   - Scoped the REFCORR16 outer-none-item override (`$foundIdx = 0`) so it does not fire when the outer list has an open `[[li...]]` before the inner opener and a matching `[[/li]]` after the inner closer, restoring proper nested `<ul><li><ul>...</ul></li></ul>` for both one-line and multiline forms.
2. **Horizontally-spaced duplicate `[[table]] [[table]]` openers (`#2617`)** — `text-wiki/Text/Wiki/Parse/Default/Tableadv.php`:
   - Extended the REFCORR85 duplicate-opener check in `process()` and `_tableadvBlock()` to match horizontally-spaced `[[table]] [ \t]*[[table]]`, keeping the outer `[[table]]` and `[[/table]]` literal in `<p>` wrappers while parsing the inner `[[table]]...[[/table]]`.
3. **`@@foo @< >@ bar@@` between raw lines (`#2618`)** — `text-wiki/Text/Wiki/Parse/Default/Raw.php`:
   - Emitted an empty `Raw` token (instead of deleting the entire line) when a discarded `@@... @<...>@ ...@@` sits between two non-empty lines, keeping surrounding lines in a single `<p>` separated by `<br />\n<br />\n` while keeping standalone `@@foo @< >@ bar@@` empty (`""`).
4. **Trailing horizontal whitespace after scored `[[span_]]` (`U1 p01a/b/c`, `p10`)** — `text-wiki/Text/Wiki/Parse/Default/Span.php`:
   - Preserved the trailing line break in `replaceScoredSpanEarly()` when horizontal whitespace immediately follows `[[/span]]` before `\n`, fixing `p\n[[span_]]x[[/span]]\t\nq`, `p\n[[span_]]x[[/span]] \nq`, `p\n\n[[span_]]x[[/span]]\t\n\nq`, and BOF `* [[span_]]x[[/span]] `.
5. **`[[hidden]]` + `[[ul]]` spurious trailing `<br />` (`U1 p05`)** — `text-wiki/Text/Wiki/Parse/Default/List.php`:
   - Narrowed the `finalizeExplicitListBoundaries()` `[[/` exclusion from all `[[/` prefixes to real unparsed block closers (`[[/(?:h?cell|row|table|div|collapsible|tab|tabview)]`), so unknown literal closers like `[[/hidden]]` consume the single newline into `trail` without emitting a spurious `<br />`.
6. **Whitespace-only `[[tab title="\t"]]` / `" "` (`U1 p07a/b`)** — `text-wiki/Text/Wiki/Parse/Default/Tabview.php`:
   - Checked PHP falsiness before `trim()` in `_tabTitle()` so explicit whitespace-only `title` attributes resolve to `""` (`<a href="javascript:;"></a>`) instead of `<em>untitled</em>`, while keeping missing titles and `title="0"` as `untitled`.
7. **Indented multiline comment between native `*` list items (`U1 p08`)** — `text-wiki/Text/Wiki/Parse/Default/List.php`:
   - Treated `Comment`-token-only lines sitting between native list items in `List::parse()` as indented blank lines (`"  \n"`), keeping `* i\n  [!--\n--]\n* j` in a single `<ul>` instead of splitting with `<p></p>`.
8. **Multiple spaces before explicit break ` _\n` (`U1 p09a/b`)** — `text-wiki/Text/Wiki/Parse/Default/Break.php`:
   - Updated `$regex` from `/ _\n/` to `/ +_\n/` so `a  _\nb` and `a   _\nb` consume all preceding spaces before `<br />`.
9. **Non-ASCII local freelink fragment percent-encoding (`U1 p11`)** — `text-wiki/Text/Wiki/Render/Xhtml/Freelink.php`:
   - Percent-encoded non-ASCII bytes (`[^\x00-\x7F]`) in local Freelink `$suffix` (`[[[a#ä]]]` -> `href="/a#%C3%A4"`), matching external Freelink behavior and live Wikidot.

## Audited issue requiring no code change

- **`#2619` (`[[size 120%]]a [[size 2\nem]]b[[/size]] c[[/size]]`)**: False positive caused by batch-page cross-case contamination in `ftml-gem-f5-center-size-20261208-041327-4242d728` (the same contaminated batch page audited for `#2570` in `REFCORR96`). Unclosed earlier cases (`s2_malformed_nl_unclosed`, `s5`, `s7`) leave 3 unclosed `[[size ...]]` openers on that page before `s8`; feeding the full saved page source to `snapshot-119` already reproduces live's exact `<div class="case-s8_malformed_nl_inside_valid"><p>[[size 120%]]a [[size 2<br />\nem]]b[<a href="/size]]">c[[/size</a>]</p></div>` output byte-for-byte.

## Validation

- `php -l` passed with zero syntax errors on all 7 modified PHP files.
- `python3 conformance/refcorr97/verify_refcorr97.py`: PASS (15 live-backed corrections, 3 nonregression controls, 7/7 `snapshot-119` before-copies).
- Full verifier sweep (all 72 `conformance/**/verify_*.py`, 8 workers): 72/72 PASS with 0 failures and zero older verifiers requiring reconciliation.
