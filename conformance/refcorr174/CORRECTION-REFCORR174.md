# REFCORR174 — Blockquote Preceding-Line Join for Scored `[[a_]]` (`#382`)

- **Issue fixed**: `Rokurolize/wikidot-php-reference#382` (witness `w59-s3-min-08`)
- **Date**: 2026-12-12
- **Owned file modified**: `text-wiki/Text/Wiki/Parse/Default/Blockquote.php`

## Root Cause
`Anchor` runs before `Blockquote`, so a scored `[[a_ ...]]...[[/a]]` on a `> ` continuation line inside a blockquote cannot see or strip the newline(s) after the preceding blockquote line (`> > deep\n>\n> [[a_ ...]]`, `> deep\n> [[a_ ...]]`, or across `> ` blank lines). When `Blockquote::process()` strips the `> ` prefixes (and skips bare `>` lines), the preceding newline(s) remain between the preceding text and the scored `Anchor:start` token, causing `Newline` to emit a spurious `<br />` (or `Paragraph` to wrap the preceding line in `<p>` across `> ` blank lines).

## Fix
In `Text_Wiki_Parse_Blockquote::process()`, when a stripped blockquote line begins with a scored `Anchor:start` token (`!empty($atok[1]['scored'])`), strip trailing newlines from the preceding plain blockquote content in `$return`, while guarding against crossing block tokens (`Blockquote`, `Heading`, `Horiz`, `Div`, `Table`, `List`, etc.), headings (`+ ...`), horizontal rules (`----`), or block directives (`[[div]]`, `[[table]]`, etc.).

## Verification
- 15 live-verified cases on `sandbox-for-codex.wikidot.com` (Account A, `w59-s3-min-08` + `w60-s2-382-*`): 1 correction + 7 variations + 7 controls.
- Full offline conformance sweep (`OFFLINE_LOCK=1 WIKIDOT_LIVE_DISABLED=1`): 163/163 green.
