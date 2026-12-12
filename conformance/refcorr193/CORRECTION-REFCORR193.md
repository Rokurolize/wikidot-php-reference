# REFCORR193 — Wave 76 Slot 3 (#432, #433, #434)

Live-verified fixes for definition-list and explicit-list interactions (`sandbox-for-codex.wikidot.com`, Account B, slugs `w76-s3-*`, 16/16 live-verified byte-exact against saved pages via authenticated AMC `list/ListPagesModule` `%%content%%`, base `cad0b4ed8922f979b3ac37733ec0fbc1951ac82f`).

## Fixes

- **#432 (`ExplicitListParser.php`, `Deflist.php`)**: `ExplicitListParser::finalizeExplicitListBoundaries()` no longer treats a `: ` definition-list line as a prose lead-in before an unscored explicit list (`[[ul]]`/`[[ol]]`), eliminating both the stray `<br />` inside `<dd>` and the swallowing of single-line `[[ul]]...[[/ul]]` after a block rule; when a scored explicit list (`[[ul_]]`/`[[ol_]]`) glues a preceding `: ` line onto its opener, `Deflist::process()` leaves that match literal instead of swallowing `<ul>...</ul>` into `<dd>`.
- **#433 (`ExplicitListParser.php`)**: `ExplicitListParser::formatLiChunk()` now preserves a `\n\n` boundary before downstream `: ` definition-list segments (`^: [^\n]*\n`) instead of prematurely wrapping them in `Paragraph` tokens without a leading newline, allowing `Deflist` to parse `<dl><dt>...</dt><dd>...</dd></dl>` inside explicit `[[li]]` items after block rules such as `----` or `~~~~>`.
- **#434 (`ExplicitListParser.php`)**: Trailing loose prose inside an explicit list after a block rule (`----` or `~~~~`) now wraps in `<p>...</p>` before non-EOF closers: `[[/li]]` preserves a `\n\n` boundary when a `Horiz`/`Clearfloat`-terminated item is followed by a blank line and loose text, and `no_li_root` is restricted to EOF or `Heading`/`Horiz` boundaries so trailing prose in a no-`[[li]]` list before `Clearfloat` or non-EOF content wraps in `<p>...</p>` while EOF and `Horiz` boundaries remain bare.

## Verification

- `conformance/refcorr193/verify_refcorr193.py`: 16/16 cases (5 corrections, 6 variations, 5 controls), all 16 live-verified on `sandbox-for-codex.wikidot.com` with Account B.
